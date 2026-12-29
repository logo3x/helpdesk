{{--
    Helper Blade component inline: reusable label with tooltip (?) icon.
    Uses Flux's <flux:tooltip> + <flux:icon.question-mark-circle>.
--}}
@php
    $labelWithTooltip = function (string $text, string $tip) {
        return "<span class='inline-flex items-center gap-1'>"
            . htmlspecialchars($text)
            . "</span>";
    };
@endphp

<div class="mx-auto max-w-2xl">
    <flux:heading size="xl" class="mb-6">Crear nuevo ticket</flux:heading>

    <form wire:submit="save" class="space-y-6">
        <flux:field>
            <flux:label class="flex items-center gap-1.5">
                Asunto
                <flux:tooltip content="Un resumen corto del problema, idealmente entre 5 y 100 caracteres. Ej: 'No puedo enviar correos'.">
                    <flux:icon.question-mark-circle class="size-4 text-zinc-400 cursor-help" />
                </flux:tooltip>
            </flux:label>
            <flux:input
                wire:model="subject"
                placeholder="Describe brevemente tu problema"
                required
            />
            <flux:error name="subject" />
        </flux:field>

        <flux:field>
            <flux:label class="flex items-center gap-1.5">
                Descripción
                <flux:tooltip content="Explica el problema con detalle: cuándo empezó, qué estabas haciendo, qué mensaje de error viste y qué has intentado. A mayor detalle, más rápido te ayudamos.">
                    <flux:icon.question-mark-circle class="size-4 text-zinc-400 cursor-help" />
                </flux:tooltip>
            </flux:label>
            <flux:textarea
                wire:model="description"
                placeholder="Describe con detalle qué ocurre, cuándo empezó y qué has intentado..."
                rows="5"
                required
            />
            <flux:error name="description" />
        </flux:field>

        {{-- Zona y contrato del solicitante: se toman del perfil; si faltan, son obligatorios. --}}
        @if ($this->needsLocation)
            <div class="space-y-4 rounded-lg border border-amber-200 bg-amber-50 p-4 dark:border-amber-500/30 dark:bg-amber-500/10">
                <div>
                    <flux:heading size="sm">¿Dónde trabajas?</flux:heading>
                    <flux:text class="mt-1 text-sm">
                        Indica tu zona y tu contrato para que el ticket llegue al agente que te atiende. Lo guardamos en tu perfil y no te lo volvemos a pedir.
                    </flux:text>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:field>
                        <flux:label>Zona <span class="text-red-500">*</span></flux:label>
                        <flux:select wire:model.live="requester_zone" placeholder="Selecciona tu zona..." :disabled="filled(auth()->user()->management_area)">
                            @foreach ($zoneOptions as $value => $label)
                                <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:error name="requester_zone" />
                    </flux:field>

                    <flux:field>
                        <flux:label>Contrato <span class="text-red-500">*</span></flux:label>
                        <flux:select wire:model="requester_project_id" placeholder="Selecciona tu contrato..." :disabled="auth()->user()->project_id !== null">
                            @foreach ($this->projectOptions as $value => $label)
                                <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:error name="requester_project_id" />
                    </flux:field>

                    <flux:field class="sm:col-span-2">
                        <flux:label>Campo <span class="text-xs font-normal text-zinc-500">(opcional)</span></flux:label>
                        @if ($this->fieldOptions !== [])
                            <flux:select wire:model.live="requester_field" placeholder="Selecciona tu campo..." wire:key="field-{{ $requester_zone }}">
                                @foreach ($this->fieldOptions as $value => $label)
                                    <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        @else
                            <flux:input wire:model="requester_field" placeholder="Escribe tu campo" />
                        @endif
                        <flux:error name="requester_field" />
                    </flux:field>
                </div>
            </div>
        @else
            <flux:text class="flex flex-wrap items-center gap-1.5 text-sm">
                <flux:icon.map-pin class="size-4 text-zinc-400" />
                Tu ubicación: <strong>{{ auth()->user()->management_area }}</strong>
                · Contrato <strong>{{ auth()->user()->project?->label }}</strong>
                @if (filled(auth()->user()->field))
                    · Campo <strong>{{ auth()->user()->field }}</strong>
                @endif
                <span class="text-zinc-400">— si cambió, actualízala en
                    <flux:link href="{{ route('profile.edit') }}" wire:navigate>tu perfil</flux:link>.</span>
            </flux:text>
        @endif

        <flux:field>
            <flux:label class="flex items-center gap-1.5">
                Categoría
                <flux:tooltip content="Selecciona el tipo de solicitud para que el ticket llegue al equipo correcto (ej: Hardware, Correo, Nómina).">
                    <flux:icon.question-mark-circle class="size-4 text-zinc-400 cursor-help" />
                </flux:tooltip>
            </flux:label>
            <flux:select wire:model.live="category_id" placeholder="Selecciona una categoría...">
                {{-- Nivel 1: departamento (optgroup) --}}
                @foreach ($categoryRootsByDept as $deptName => $roots)
                    <optgroup label="{{ $deptName }}">
                        {{-- Nivel 2: categoría padre; si tiene hijas, también
                             aparece como "general" para poder elegir al padre. --}}
                        @foreach ($roots as $root)
                            @if ($root->children->isNotEmpty())
                                <option value="{{ $root->id }}" @selected((int) $category_id === (int) $root->id)>
                                    &nbsp;&nbsp;{{ $root->name }}
                                </option>
                                {{-- Nivel 3: categorías hijas, con indent extra. --}}
                                @foreach ($root->children as $child)
                                    <option value="{{ $child->id }}" @selected((int) $category_id === (int) $child->id)>
                                        &nbsp;&nbsp;&nbsp;&nbsp;└─ {{ $child->name }}
                                    </option>
                                @endforeach
                            @else
                                <option value="{{ $root->id }}" @selected((int) $category_id === (int) $root->id)>
                                    &nbsp;&nbsp;{{ $root->name }}
                                </option>
                            @endif
                        @endforeach
                    </optgroup>
                @endforeach
            </flux:select>
            <flux:error name="category_id" />

            @php($selectedCat = $category_id ? ($categoriesIndex[(int) $category_id] ?? null) : null)
            @if ($selectedCat && $selectedCat->department)
                <div class="mt-2 flex items-center gap-3 rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900 dark:border-sky-900/40 dark:bg-sky-950/30 dark:text-sky-200">
                    @if ($selectedCat->displayIcon())
                        {{-- Icono visual grande de la categoría seleccionada --}}
                        <span class="shrink-0" style="width:1.75rem;height:1.75rem;color:rgb(2 132 199);">
                            @svg($selectedCat->displayIcon(), 'w-7 h-7')
                        </span>
                    @else
                        <flux:icon.information-circle class="shrink-0 size-6 text-sky-600" />
                    @endif
                    <div>
                        <span class="font-semibold">{{ $selectedCat->name }}</span>
                        <span class="text-sky-700/80 dark:text-sky-300/80"> · llega al equipo de </span>
                        <strong>{{ $selectedCat->department->name }}</strong>
                    </div>
                </div>
            @endif
        </flux:field>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <flux:field>
                <flux:label class="flex items-center gap-1.5">
                    Impacto
                    <flux:tooltip content="Alcance del problema: Bajo (solo a ti), Medio (a tu equipo o área), Alto (a toda la empresa o una operación crítica).">
                        <flux:icon.question-mark-circle class="size-4 text-zinc-400 cursor-help" />
                    </flux:tooltip>
                </flux:label>
                <flux:select wire:model.live="impact">
                    <flux:select.option value="bajo">Bajo</flux:select.option>
                    <flux:select.option value="medio">Medio</flux:select.option>
                    <flux:select.option value="alto">Alto</flux:select.option>
                </flux:select>
            </flux:field>

            <flux:field>
                <flux:label class="flex items-center gap-1.5">
                    Urgencia
                    <flux:tooltip content="Qué tan rápido necesitas solución: Baja (puede esperar unos días), Media (hoy o mañana), Alta (bloquea tu trabajo ahora y no hay alternativa).">
                        <flux:icon.question-mark-circle class="size-4 text-zinc-400 cursor-help" />
                    </flux:tooltip>
                </flux:label>
                <flux:select wire:model.live="urgency">
                    <flux:select.option value="baja">Baja</flux:select.option>
                    <flux:select.option value="media">Media</flux:select.option>
                    <flux:select.option value="alta">Alta</flux:select.option>
                </flux:select>
            </flux:field>

            <flux:field>
                <flux:label class="flex items-center gap-1.5">
                    Prioridad calculada
                    <flux:tooltip content="Se calcula automáticamente desde Impacto × Urgencia según la matriz ITIL. Determina el tiempo de respuesta (SLA).">
                        <flux:icon.question-mark-circle class="size-4 text-zinc-400 cursor-help" />
                    </flux:tooltip>
                </flux:label>
                <flux:badge size="lg" color="zinc" class="mt-1">
                    {{ $this->computedPriority }}
                </flux:badge>
            </flux:field>
        </div>

        <flux:field>
            <flux:label class="flex items-center gap-1.5">
                Adjuntos
                <flux:tooltip content="Opcional. Adjunta capturas de pantalla, documentos o logs que ayuden a entender el problema. Se permiten imágenes, PDF, Word, Excel, PowerPoint, TXT, CSV, ZIP y RAR. Máximo 5 archivos de 10 MB cada uno.">
                    <flux:icon.question-mark-circle class="size-4 text-zinc-400 cursor-help" />
                </flux:tooltip>
            </flux:label>
            <input
                type="file"
                wire:model="attachments"
                multiple
                accept="{{ collect(\App\Services\TicketAttachmentService::ALLOWED_EXTENSIONS)->map(fn ($extension) => '.'.$extension)->implode(',') }}"
                class="block w-full text-sm text-zinc-500 file:mr-4 file:rounded-lg file:border-0 file:bg-zinc-100 file:px-4 file:py-2 file:text-sm file:font-medium hover:file:bg-zinc-200 dark:text-zinc-400 dark:file:bg-zinc-700 dark:hover:file:bg-zinc-600"
            />
            @error('attachments.*') <flux:text class="mt-1 text-sm text-red-500">{{ $message }}</flux:text> @enderror
            <div wire:loading wire:target="attachments" class="mt-1">
                <flux:text size="sm" class="text-zinc-400">Subiendo archivos...</flux:text>
            </div>
        </flux:field>

        <div class="flex items-center justify-end gap-3 pt-4">
            <flux:button :href="route('portal.tickets.index')" variant="ghost" wire:navigate>
                Cancelar
            </flux:button>
            <flux:button type="submit" variant="primary">
                Enviar ticket
            </flux:button>
        </div>
    </form>
</div>
