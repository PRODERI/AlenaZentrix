@extends('emails.layout')

@section('title', 'Preoperacional con novedades — ' . $preoperacional->placa)

@section('content')
    <div class="greeting">Preoperacional de motocicleta con novedades</div>

    <div class="alert danger">
        El preoperacional de inicio de <strong>{{ $preoperacional->nombre_completo }}</strong> tiene
        <strong>{{ count($fallas) }}</strong> punto(s) que no cumplen.
    </div>

    <div class="section">
        <div class="section-title">Datos del preoperacional</div>
        <div class="detail-row">
            <span class="detail-label">Conductor</span>
            <span class="detail-value">{{ $preoperacional->nombre_completo }}</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Cédula</span>
            <span class="detail-value">{{ $preoperacional->cedula }}</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Placa</span>
            <span class="detail-value">{{ $preoperacional->placa }}</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Fecha</span>
            <span class="detail-value">{{ $preoperacional->fecha->format('d/m/Y') }}</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Hora</span>
            <span class="detail-value">{{ $preoperacional->horaCorta() }}</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Ubicación</span>
            <span class="detail-value">
                @if ($preoperacional->tieneUbicacion())
                    <a href="{{ $preoperacional->urlDelMapa() }}">Ver en el mapa ({{ $preoperacional->latitud }}, {{ $preoperacional->longitud }})</a>
                @else
                    Sin ubicación
                @endif
            </span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Kilometraje</span>
            <span class="detail-value">{{ number_format($preoperacional->kilometraje, 0, ',', '.') }} km</span>
        </div>
    </div>

    <div class="section">
        <div class="section-title">Puntos que no cumplen</div>
        @foreach ($fallas as $falla)
            <div class="detail-row" style="color: #7f1d1d; font-weight: 600;">
                <span style="margin-right: 10px;">&#10008;</span>
                <span>{{ $falla['grupo'] }} — {{ $falla['punto'] }}</span>
            </div>
        @endforeach
    </div>

    <div class="section">
        <div class="section-title">Observaciones / novedades</div>
        <div class="detail-row">
            <span class="detail-value">{{ filled($preoperacional->observaciones) ? $preoperacional->observaciones : 'Sin observaciones.' }}</span>
        </div>
    </div>
@endsection
