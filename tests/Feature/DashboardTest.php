<?php

use App\Filament\Widgets\OrdenesStatsOverview;
use App\Models\Company;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('dashboard shows company name when user has a company', function () {
    $company = Company::factory()->create(['nombre' => 'Gases del Caribe']);
    $user = User::factory()->create(['company_id' => $company->id]);
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertSee('Gases del Caribe');
});

test('dashboard shows company logo img when company has logo', function () {
    $company = Company::factory()->create([
        'nombre' => 'Gases del Caribe',
        'logo' => 'https://example.com/logo.svg',
    ]);
    $user = User::factory()->create(['company_id' => $company->id]);
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertSee('https://example.com/logo.svg');
});

test('superadmin is redirected from regular dashboard to superadmin dashboard', function () {
    $user = User::factory()->superadmin()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('superadmin.dashboard'));
});

test('las tarjetas de resumen del panel van de dos en dos en el celular', function () {
    $columnas = (new ReflectionMethod(OrdenesStatsOverview::class, 'getColumns'))
        ->invoke(new class extends OrdenesStatsOverview
        {
            protected function getStats(): array
            {
                return array_fill(0, 4, Stat::make('x', 1));
            }
        });

    expect($columnas)->toMatchArray(['default' => 2, '@xl' => 4, '!@lg' => 4]);
});
