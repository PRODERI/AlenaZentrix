<div class="space-y-6">
    <div>
        <flux:heading size="lg">Envío diario del Excel por correo</flux:heading>
        <flux:text class="mt-1 text-sm">
            A la hora y los días que elijas, el sistema envía por correo el Excel de la auditoría de suspensiones con los
            registros que llegaron desde el último envío: cada correo empieza donde terminó el anterior y no queda nada por fuera.
            El primero trae lo que llegue desde que enciendes el envío. La hora es la de Colombia.
        </flux:text>
    </div>

    <form wire:submit="guardar" class="space-y-5">
        <div class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:switch wire:model.live="activo" label="Enviar el Excel automáticamente" align="left"
                description="Si está apagado no se envía nada, aunque estén llenos los demás campos." />
        </div>

        <div class="grid items-start gap-4 sm:grid-cols-2">
            <div>
                <flux:input type="time" wire:model="hora" label="Hora del envío" />
                @error('hora') <flux:text class="mt-1 text-xs text-red-600">{{ $message }}</flux:text> @enderror
                <flux:text class="mt-1 text-xs">Hora de Colombia. Lo que llegue después de esta hora sale en el correo del siguiente día elegido.</flux:text>
            </div>

            <div>
                <flux:checkbox.group wire:model="dias" label="Días en que se envía">
                    <div class="mt-1 grid grid-cols-2 gap-x-4 gap-y-1">
                        @foreach ($nombresDeDias as $numero => $nombre)
                            <flux:checkbox value="{{ $numero }}" label="{{ $nombre }}" />
                        @endforeach
                    </div>
                </flux:checkbox.group>
                @error('dias') <flux:text class="mt-1 text-xs text-red-600">{{ $message }}</flux:text> @enderror
            </div>
        </div>

        <div>
            <flux:radio.group wire:model="registrosAEnviar" label="Suspensiones que lleva el Excel">
                @foreach ($opcionesDeRegistros as $valor => $nombre)
                    <flux:radio value="{{ $valor }}" label="{{ $nombre }}" />
                @endforeach
            </flux:radio.group>
            @error('registrosAEnviar') <flux:text class="mt-1 text-xs text-red-600">{{ $message }}</flux:text> @enderror
            <flux:text class="mt-1 text-xs">Aplica también a la prueba y al envío de un período. El resumen del correo cuenta solo lo que lleva el Excel.</flux:text>
        </div>

        <div>
            <flux:textarea wire:model="destinatarios" label="Correos que reciben el Excel" rows="3" placeholder="uno@empresa.com&#10;otro@empresa.com" />
            @error('destinatarios') <flux:text class="mt-1 text-xs text-red-600">{{ $message }}</flux:text> @enderror
            <flux:text class="mt-1 text-xs">
                Uno por línea o separados por coma, hasta 10. El Excel trae contratos y nombres de técnicos: envíalo solo a personas autorizadas.
            </flux:text>
        </div>

        <div>
            <flux:input wire:model="asunto" label="Asunto" />
            @error('asunto') <flux:text class="mt-1 text-xs text-red-600">{{ $message }}</flux:text> @enderror
            <flux:text class="mt-1 text-xs">Puedes usar <code>{fecha}</code> y <code>{registros}</code>: se reemplazan por la fecha del día y la cantidad de registros.</flux:text>
        </div>

        <div>
            <flux:textarea wire:model="mensaje" label="Mensaje del correo" rows="5" />
            @error('mensaje') <flux:text class="mt-1 text-xs text-red-600">{{ $message }}</flux:text> @enderror
            <flux:text class="mt-1 text-xs">Debajo del mensaje el correo muestra el resumen del día (registros, con errores y con alertas).</flux:text>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <flux:button type="submit" variant="primary" icon="check">Guardar</flux:button>
            <flux:button type="button" wire:click="enviarPrueba" icon="paper-airplane" wire:loading.attr="disabled" wire:target="enviarPrueba">
                <span wire:loading.remove wire:target="enviarPrueba">Enviarme una prueba</span>
                <span wire:loading wire:target="enviarPrueba">Enviando…</span>
            </flux:button>
        </div>
        <flux:text class="text-xs">La prueba se envía solo a tu correo, con lo que ves en pantalla y lo que llevaría el próximo envío. No cuenta como un envío: no mueve el punto desde el cual empieza el siguiente.</flux:text>
    </form>

    <flux:separator />

    <form wire:submit="enviarManual" class="space-y-4">
        <div>
            <flux:heading>Enviar el Excel de un período</flux:heading>
            <flux:text class="mt-1 text-sm">
                Elige desde y hasta cuándo llegaron los registros (hora de Colombia, máximo 31 días) y a quién enviarlo.
                No cambia el punto desde el cual empieza el próximo envío automático.
            </flux:text>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <flux:input type="datetime-local" wire:model="manualDesde" label="Desde" />
            <flux:input type="datetime-local" wire:model="manualHasta" label="Hasta" />
        </div>
        <flux:textarea wire:model="manualDestinatarios" label="Correos" rows="2" description="Uno por línea o separados por coma." />
        <flux:button type="submit" icon="paper-airplane" wire:loading.attr="disabled" wire:target="enviarManual">
            <span wire:loading.remove wire:target="enviarManual">Enviar este período</span>
            <span wire:loading wire:target="enviarManual">Enviando…</span>
        </flux:button>
    </form>

    <flux:separator />

    <div class="space-y-3">
        <flux:heading>Últimos envíos</flux:heading>

        @forelse ($envios as $envio)
            <div class="flex flex-wrap items-start justify-between gap-2 rounded-lg border border-zinc-200 p-3 text-sm dark:border-zinc-700" wire:key="envio-{{ $envio->id }}">
                <div>
                    <div class="font-medium">
                        {{ $envio->created_at->format('d/m/Y h:i a') }}
                        <span class="text-xs font-normal text-zinc-500">· {{ $origenes[$envio->origen] ?? $envio->origen }}</span>
                    </div>
                    <div class="text-xs text-zinc-500">{{ implode(', ', $envio->destinatarios) }} · {{ $envio->registros }} registro(s)@if ($envio->desde && $envio->hasta) · llegados del {{ $envio->desde->format('d/m h:i a') }} al {{ $envio->hasta->format('d/m h:i a') }}@endif</div>
                    @if ($envio->error)
                        <div class="mt-1 text-xs text-red-600">{{ $envio->error }}</div>
                    @endif
                    <div class="mt-2 flex flex-wrap items-center gap-2">
                        @if ($envio->estado === 'enviado')
                            @if ($envio->llevaAdjunto())
                                <span class="rounded-full bg-blue-100 px-2 py-0.5 text-xs font-semibold text-blue-800">Con Excel adjunto</span>
                            @else
                                <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-xs font-semibold text-zinc-700">Sin adjunto (0 registros)</span>
                            @endif
                        @endif
                        @if ($envio->tieneCopia())
                            <flux:button size="xs" icon="arrow-down-tray" wire:click="descargar('{{ $envio->id }}')">Descargar Excel</flux:button>
                        @endif
                        @if ($envio->asunto !== null)
                            <flux:button size="xs" icon="envelope-open" wire:click="verMensaje('{{ $envio->id }}')">Ver mensaje</flux:button>
                        @endif
                        @if ($envio->desde && $envio->hasta && ($envio->llevaAdjunto() || $envio->estado === 'fallido'))
                            <flux:button size="xs" icon="arrow-path" wire:click="prepararReenvio('{{ $envio->id }}')">Enviar de nuevo</flux:button>
                        @endif
                    </div>
                </div>
                <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $envio->estado === 'enviado' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' }}">
                    {{ $envio->estado === 'enviado' ? 'Enviado' : 'Falló' }}
                </span>
            </div>
        @empty
            <flux:text class="text-sm">Todavía no se ha enviado nada.</flux:text>
        @endforelse

        @if ($envios->hasPages())
            {{ $envios->links(data: ['scrollTo' => false]) }}
        @endif
    </div>

    <flux:modal name="ver-mensaje" class="w-full max-w-lg">
        @if ($envioParaVer)
            <div class="space-y-3">
                <flux:heading size="lg">Mensaje enviado</flux:heading>
                <dl class="space-y-2 text-sm">
                    <div><dt class="text-xs text-zinc-500">Fecha</dt><dd>{{ $envioParaVer->created_at->format('d/m/Y h:i a') }} · {{ $origenes[$envioParaVer->origen] ?? $envioParaVer->origen }}</dd></div>
                    <div><dt class="text-xs text-zinc-500">Para</dt><dd>{{ implode(', ', $envioParaVer->destinatarios) }}</dd></div>
                    <div><dt class="text-xs text-zinc-500">Asunto</dt><dd class="font-medium">{{ $envioParaVer->asunto }}</dd></div>
                    <div><dt class="text-xs text-zinc-500">Mensaje</dt><dd class="whitespace-pre-line">{{ $envioParaVer->mensaje }}</dd></div>
                    <div><dt class="text-xs text-zinc-500">Registros</dt><dd>{{ $envioParaVer->registros }}@if ($envioParaVer->desde && $envioParaVer->hasta) · llegados del {{ $envioParaVer->desde->format('d/m h:i a') }} al {{ $envioParaVer->hasta->format('d/m h:i a') }}@endif</dd></div>
                    <div>
                        <dt class="text-xs text-zinc-500">Adjunto</dt>
                        <dd>
                            @if ($envioParaVer->llevaAdjunto())
                                {{ $envioParaVer->archivo_nombre ?? 'Excel de la auditoría' }}@if ($envioParaVer->archivo_tamano) ({{ number_format($envioParaVer->archivo_tamano / 1024, 0) }} KB)@endif
                                @unless ($envioParaVer->tieneCopia())
                                    <span class="text-xs text-zinc-500">· la copia ya no está guardada</span>
                                @endunless
                            @else
                                Sin adjunto
                            @endif
                        </dd>
                    </div>
                </dl>
                <div class="flex justify-end"><flux:modal.close><flux:button variant="ghost">Cerrar</flux:button></flux:modal.close></div>
            </div>
        @endif
    </flux:modal>

    <flux:modal name="reenviar-excel" class="w-full max-w-md">
        <form wire:submit="reenviar" class="space-y-4">
            <flux:heading size="lg">Enviar de nuevo</flux:heading>
            <flux:text class="text-sm">Se manda otra vez el Excel de ese mismo período (el mismo archivo, si su copia sigue guardada). Puedes cambiar los destinatarios.</flux:text>
            <flux:textarea wire:model="reenvioDestinatarios" label="Correos" rows="3" description="Uno por línea o separados por coma." />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" icon="paper-airplane" wire:loading.attr="disabled" wire:target="reenviar">Enviar</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
