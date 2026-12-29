<?php

namespace App\Livewire\Portal;

use App\Enums\ManagementArea;
use App\Enums\TicketImpact;
use App\Enums\TicketPriority;
use App\Enums\TicketUrgency;
use App\Models\Category;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkField;
use App\Services\TicketAttachmentService;
use App\Services\TicketService;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

#[Layout('layouts.portal')]
#[Title('Crear ticket')]
class CreateTicket extends Component
{
    use WithFileUploads;

    public string $subject = '';

    public string $description = '';

    public ?int $category_id = null;

    public string $impact = 'medio';

    public string $urgency = 'media';

    /** @var array<int, TemporaryUploadedFile> */
    public array $attachments = [];

    /** Zona del solicitante (gerencia); se pide solo si el perfil no la tiene. */
    public string $requester_zone = '';

    /** Campo del solicitante (opcional); se pide junto con la zona y el contrato. */
    public string $requester_field = '';

    /** Contrato del solicitante; obligatorio si el perfil no lo tiene. */
    public ?int $requester_project_id = null;

    public function mount(): void
    {
        $user = $this->requester();

        $this->requester_zone = (string) ($user->management_area ?? '');
        $this->requester_field = (string) ($user->field ?? '');
        $this->requester_project_id = $user->project_id;
    }

    /** True si falta la zona o el contrato en el perfil y hay que pedirlos. */
    public function getNeedsLocationProperty(): bool
    {
        $user = $this->requester();

        return blank($user->management_area) || $user->project_id === null;
    }

    /**
     * Contratos activos para el select: id => "código · nombre".
     *
     * @return array<int, string>
     */
    public function getProjectOptionsProperty(): array
    {
        return Project::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'code', 'name'])
            ->mapWithKeys(fn (Project $project): array => [$project->id => $project->label])
            ->all();
    }

    /** Al elegir un campo ligado a un contrato, se propone ese contrato. */
    public function updatedRequesterField(): void
    {
        if ($this->requester_project_id === null) {
            $this->requester_project_id = WorkField::findByName($this->requester_field)?->project_id;
        }
    }

    /**
     * Campos del catálogo para la zona elegida.
     *
     * @return array<string, string>
     */
    public function getFieldOptionsProperty(): array
    {
        return WorkField::options($this->requester_zone ?: null);
    }

    public function updatedRequesterZone(): void
    {
        if ($this->requester_field !== '' && ! array_key_exists($this->requester_field, $this->fieldOptions)) {
            $this->requester_field = '';
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'subject' => ['required', 'string', 'min:5', 'max:255'],
            'description' => ['required', 'string', 'min:10', 'max:5000'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'impact' => ['required', Rule::enum(TicketImpact::class)],
            'urgency' => ['required', Rule::enum(TicketUrgency::class)],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => TicketAttachmentService::uploadRules(),
            ...$this->locationRules(),
        ];
    }

    /**
     * Reglas de ubicación: solo aplican si al perfil le falta la zona o el
     * contrato. Zona y contrato son obligatorios; el campo es opcional.
     *
     * @return array<string, mixed>
     */
    protected function locationRules(): array
    {
        if (! $this->needsLocation) {
            return [];
        }

        return [
            'requester_zone' => ['required', Rule::enum(ManagementArea::class)],
            'requester_project_id' => ['required', 'integer', Rule::exists('projects', 'id')->where('is_active', true)],
            'requester_field' => $this->fieldOptions !== []
                ? ['nullable', 'string', Rule::in(array_keys($this->fieldOptions))]
                : ['nullable', 'string', 'max:100'],
        ];
    }

    protected function requester(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'subject' => 'asunto',
            'description' => 'descripción',
            'category_id' => 'categoría',
            'impact' => 'impacto',
            'urgency' => 'urgencia',
            'attachments' => 'adjuntos',
            'attachments.*' => 'adjunto',
            'requester_zone' => 'zona',
            'requester_field' => 'campo',
            'requester_project_id' => 'contrato',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'attachments.*.mimes' => 'Ese tipo de archivo no se permite. Adjunta imágenes, PDF, Word, Excel, PowerPoint, TXT, CSV, ZIP o RAR.',
            'attachments.*.extensions' => 'Ese tipo de archivo no se permite. Adjunta imágenes, PDF, Word, Excel, PowerPoint, TXT, CSV, ZIP o RAR.',
        ];
    }

    public function getComputedPriorityProperty(): string
    {
        return TicketPriority::fromMatrix(
            TicketImpact::tryFrom($this->impact) ?? TicketImpact::Medio,
            TicketUrgency::tryFrom($this->urgency) ?? TicketUrgency::Media,
        )->getLabel();
    }

    public function save(): void
    {
        $data = $this->validate();

        $ticket = app(TicketService::class)->create($this->requester(), $data);

        foreach ($this->attachments as $file) {
            $ticket->addMedia($file->getRealPath())
                ->usingFileName($file->getClientOriginalName())
                ->toMediaCollection(TicketAttachmentService::COLLECTION);
        }

        Flux::toast(
            text: "Ticket {$ticket->number} creado correctamente.",
            variant: 'success',
        );

        $this->redirectRoute('portal.tickets.show', $ticket, navigate: true);
    }

    public function render(): View
    {
        // Jerarquía final:
        //   Departamento (optgroup)
        //     └── Categoría padre
        //           └── Categoría hija
        //     └── Categoría suelta (sin hijas)
        $all = Category::query()
            ->where('is_active', true)
            ->with([
                'department:id,name',
                'children' => fn ($q) => $q->where('is_active', true)
                    ->orderBy('sort_order')
                    ->orderBy('name'),
            ])
            ->orderBy('name')
            ->get(['id', 'department_id', 'parent_id', 'name', 'icon']);

        // Agrupadas por departamento, cada grupo con sus categorías RAÍZ.
        // Las hijas van anidadas dentro de su padre vía children.
        $rootsByDept = $all
            ->whereNull('parent_id')
            ->sortBy('department.name')
            ->groupBy(fn ($cat) => $cat->department?->name ?? 'Sin departamento');

        return view('livewire.portal.create-ticket', [
            'categoryRootsByDept' => $rootsByDept,
            'categoriesIndex' => $all->keyBy('id'),
            'zoneOptions' => ManagementArea::options(),
        ]);
    }
}
