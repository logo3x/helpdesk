<?php

namespace App\Livewire\Portal;

use App\Models\MaintenanceSurvey;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.portal')]
#[Title('Encuesta de mantenimiento')]
class MaintenanceSurveyResponse extends Component
{
    public MaintenanceSurvey $survey;

    public int $rating = 0;

    public string $comment = '';

    public function mount(string $token): void
    {
        $this->survey = MaintenanceSurvey::where('token', $token)->firstOrFail();

        // Solo el custodio asignado puede responder
        abort_if(auth()->id() !== $this->survey->user_id, 403);
    }

    public function submit(): void
    {
        $this->validate([
            'rating' => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string|max:500',
        ]);

        if (! $this->survey->isPending()) {
            Flux::toast(text: 'Ya respondiste esta encuesta.', variant: 'warning');

            return;
        }

        $this->survey->forceFill([
            'rating' => $this->rating,
            'comment' => $this->comment ?: null,
            'responded_at' => now(),
        ])->save();

        Flux::toast(text: 'Tu calificación fue registrada.', heading: '¡Gracias por tu respuesta!', variant: 'success');

        $this->redirect(route('portal.assets.index'), navigate: true);
    }

    public function render(): View
    {
        return view('livewire.portal.maintenance-survey-response', [
            'survey' => $this->survey,
        ]);
    }
}
