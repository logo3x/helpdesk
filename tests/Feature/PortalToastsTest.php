<?php

use App\Livewire\Portal\MaintenanceSurveyResponse;
use App\Models\Asset;
use App\Models\MaintenanceSurvey;
use App\Models\User;
use Livewire\Livewire;

it('agradece la encuesta de mantenimiento con un aviso que el portal sí muestra', function () {
    $user = User::factory()->create();
    $survey = MaintenanceSurvey::create(['asset_id' => Asset::factory()->create()->id, 'user_id' => $user->id]);

    $this->actingAs($user);

    Livewire::test(MaintenanceSurveyResponse::class, ['token' => $survey->token])
        ->set('rating', 5)
        ->call('submit')
        ->assertDispatched('toast-show')
        ->assertRedirect(route('portal.assets.index'));

    expect($survey->fresh()->rating)->toBe(5);
});

it('avisa en el portal si la encuesta de mantenimiento ya fue respondida', function () {
    $user = User::factory()->create();
    $survey = MaintenanceSurvey::create(['asset_id' => Asset::factory()->create()->id, 'user_id' => $user->id, 'rating' => 4, 'responded_at' => now()]);

    $this->actingAs($user);

    Livewire::test(MaintenanceSurveyResponse::class, ['token' => $survey->token])
        ->set('rating', 5)
        ->call('submit')
        ->assertDispatched('toast-show');

    expect($survey->fresh()->rating)->toBe(4);
});

it('el portal no usa notificaciones de Filament, que su layout no muestra', function () {
    foreach (glob(app_path('Livewire/Portal/*.php')) as $file) {
        expect(file_get_contents($file))->not->toContain('Filament\\Notifications\\Notification');
    }
});
