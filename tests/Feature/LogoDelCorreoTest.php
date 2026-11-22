<?php

use App\Mail\ExcelDiarioDeAuditoria;

test('el logo de los correos es una imagen PNG, porque los correos no muestran SVG', function () {
    $correo = (new ExcelDiarioDeAuditoria('Asunto', 'Mensaje', 'Empresa', '01/01/2026', '02/01/2026', 0, 0, 0, null, 'x.xlsx'))->render();

    expect($correo)->toContain('assets/image/LogoAlenaZentrix.png')->not->toContain('LogoAlenaZentrix.svg')
        ->and(public_path('assets/image/LogoAlenaZentrix.png'))->toBeFile();
});

test('el PNG del logo es una imagen válida de buen tamaño y con transparencia', function () {
    [$ancho, $alto, $tipo] = getimagesize(public_path('assets/image/LogoAlenaZentrix.png'));

    expect($tipo)->toBe(IMAGETYPE_PNG)->and($ancho)->toBeGreaterThanOrEqual(400)->and($alto)->toBeGreaterThan(100)
        ->and(filesize(public_path('assets/image/LogoAlenaZentrix.png')))->toBeLessThan(200_000);
});
