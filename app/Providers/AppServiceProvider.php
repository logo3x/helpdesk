<?php

namespace App\Providers;

use App\Mail\MicrosoftGraphTransport;
use App\Notifications\Channels\FailSafeMailChannel;
use App\Services\DemoLlmService;
use App\Services\LlmService;
use Carbon\CarbonImmutable;
use Filament\Resources\Resource;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use SocialiteProviders\Manager\SocialiteWasCalled;
use SocialiteProviders\Microsoft\MicrosoftExtendSocialite;
use Spatie\Activitylog\Models\Activity;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Modo demo: reemplaza el LlmService real por un mock determinista
        // que devuelve borradores prefabricados al instante. Útil para
        // grabar videos sin depender del rate-limit de OpenRouter.
        // Activar con DEMO_LLM_MOCK=true en .env (NO usar en producción).
        if (env('DEMO_LLM_MOCK') === true || env('DEMO_LLM_MOCK') === 'true') {
            $this->app->singleton(LlmService::class, DemoLlmService::class);
        }

        // TEMPORAL: un fallo de correo no interrumpe la acción del usuario.
        // Ver App\Notifications\Channels\FailSafeMailChannel.
        $this->app->bind(MailChannel::class, FailSafeMailChannel::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        // Filament pone En Mayúsculas Cada Palabra de los nombres de recurso
        // (estilo inglés: «Base De Conocimiento»). En español va solo la primera.
        Resource::titleCaseModelLabel(false);

        Mail::extend('graph', fn (array $config) => new MicrosoftGraphTransport(
            tenantId: (string) $config['tenant_id'],
            clientId: (string) $config['client_id'],
            clientSecret: (string) $config['client_secret'],
            sender: (string) $config['sender'],
        ));

        // Bitácora: cada registro guarda la IP desde donde se hizo la acción.
        Activity::creating(function (Activity $activity): void {
            if (app()->runningInConsole() && ! app()->runningUnitTests()) {
                return;
            }

            $activity->properties = collect($activity->properties ?? [])
                ->put('ip', $activity->properties?->get('ip') ?? request()->ip());
        });

        // Register Socialite Microsoft provider from socialiteproviders/microsoft
        Event::listen(
            SocialiteWasCalled::class,
            MicrosoftExtendSocialite::class.'@handle',
        );

        // Gate::before — el rol `admin` obtiene bypass total, igual que
        // `super_admin` (que ya tiene bypass configurado en Shield).
        // Sin esto, un admin sin permisos asignados uno por uno no ve
        // resources como KB, roles, canned responses, etc.
        //
        // Devuelve null (no true) para NO cortar el pipeline cuando el
        // usuario no es admin — deja que sigan corriendo las policies
        // normales.
        Gate::before(function ($user, string $ability) {
            if (method_exists($user, 'hasRole') && $user->hasRole('admin')) {
                return true;
            }

            return null;
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        if (str_starts_with(config('app.url', ''), 'https://')) {
            URL::forceScheme('https');
        }

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
