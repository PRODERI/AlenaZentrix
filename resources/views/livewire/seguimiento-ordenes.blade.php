<div class="flex flex-col gap-6">
    <flux:card data-test="zonas-con-hallazgos">
        <flux:heading>Zonas con más hallazgos</flux:heading>
        <flux:text class="text-xs">Barrios de las órdenes creadas del {{ $periodo }}. Efectividad = positivas ÷ órdenes con resultado.</flux:text>

        @if ($zonas->isEmpty())
            <flux:text class="mt-3">No hay resultados positivos en el periodo.</flux:text>
        @else
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700">
                            <th class="py-2">Barrio</th>
                            <th class="py-2 text-center">Con resultado</th>
                            <th class="py-2 text-center">Positivas</th>
                            <th class="py-2 text-center">Efectividad</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($zonas as $zona)
                            <tr wire:key="zona-{{ $zona['barrio'] }}">
                                <td class="py-2">{{ $zona['barrio'] }}</td>
                                <td class="py-2 text-center">{{ $zona['con_resultado'] }}</td>
                                <td class="py-2 text-center font-semibold">{{ $zona['positivos'] }}</td>
                                <td class="py-2 text-center">{{ $zona['efectividad'] }} %</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-3 print:hidden">{{ $zonas->links(data: ['scrollTo' => false]) }}</div>
        @endif
    </flux:card>

    <flux:card data-test="tabla-seguimiento-tecnicos">
        <flux:heading>Desempeño por técnico</flux:heading>
        <flux:text class="text-xs">Órdenes creadas del {{ $periodo }}. Avance = completadas ÷ asignadas.</flux:text>

        @if ($tecnicos->isEmpty())
            <flux:text class="mt-3">No hay órdenes asignadas en el periodo.</flux:text>
        @else
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700">
                            <th class="py-2">Técnico</th>
                            <th class="py-2 text-center">Asignadas</th>
                            <th class="py-2 text-center">Completadas</th>
                            <th class="py-2 text-center">Vencidas</th>
                            <th class="py-2 text-center">Avance</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($tecnicos as $fila)
                            <tr wire:key="tecnico-{{ $fila['id'] }}">
                                <td class="py-2">{{ $fila['tecnico'] }}</td>
                                <td class="py-2 text-center">{{ $fila['asignadas'] }}</td>
                                <td class="py-2 text-center">{{ $fila['completadas'] }}</td>
                                <td class="py-2 text-center {{ $fila['vencidas'] > 0 ? 'font-semibold text-red-600' : '' }}">{{ $fila['vencidas'] }}</td>
                                <td class="py-2 text-center font-semibold {{ $fila['avance'] >= 80 ? 'text-green-600' : ($fila['avance'] >= 50 ? 'text-amber-600' : 'text-red-600') }}">{{ $fila['avance'] }} %</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-3 print:hidden">{{ $tecnicos->links(data: ['scrollTo' => false]) }}</div>
        @endif
    </flux:card>
</div>
