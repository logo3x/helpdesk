<?php

use App\Models\Ticket;
use App\Models\TicketComment;
use App\Services\MarkdownRenderer;

it('MarkdownRenderer::plain quita las marcas de Markdown', function () {
    expect(MarkdownRenderer::plain('📝 **Resolución enviada** de `TI` → `RRHH`.'))
        ->toBe('📝 Resolución enviada de TI → RRHH.')
        ->and(MarkdownRenderer::plain(str_repeat('palabra ', 50), 20))->toEndWith('...');
});

it('los eventos internos de la conversación no muestran asteriscos', function () {
    $ticket = Ticket::factory()->create();
    TicketComment::create([
        'ticket_id' => $ticket->id,
        'user_id' => $ticket->assigned_to_id ?? $ticket->requester_id,
        'body' => '📝 **Resolución enviada a aprobación** por Carlos Rojas.',
        'is_private' => true,
        'is_system_event' => true,
        'event_type' => 'resolution_submitted',
    ]);

    $html = view('filament.soporte.tickets.conversation', ['getRecord' => fn () => $ticket])->render();

    expect($html)->toContain('Resolución enviada a aprobación por Carlos Rojas.')
        ->not->toContain('**Resolución');
});
