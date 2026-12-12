<?php

use App\Enums\EpicStatus;
use App\Models\Epic;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

test('searching the epics list matches on name', function () {
    Epic::factory()->create(['name' => 'Payment gateway', 'description' => null, 'status' => EpicStatus::Active]);
    Epic::factory()->create(['name' => 'Mobile app', 'description' => null, 'status' => EpicStatus::Active]);

    Livewire::test('pages::epics.index')
        ->set('search', 'payment')
        ->assertSee('Payment gateway')
        ->assertDontSee('Mobile app');
});

test('searching the epics list matches on description', function () {
    Epic::factory()->create(['name' => 'Alpha', 'description' => 'Handles invoicing', 'status' => EpicStatus::Active]);
    Epic::factory()->create(['name' => 'Beta', 'description' => 'Handles shipping', 'status' => EpicStatus::Active]);

    Livewire::test('pages::epics.index')
        ->set('search', 'invoicing')
        ->assertSee('Alpha')
        ->assertDontSee('Beta');
});

test('clearing the search shows the epics again', function () {
    Epic::factory()->create(['name' => 'Alpha', 'description' => null, 'status' => EpicStatus::Active]);
    Epic::factory()->create(['name' => 'Beta', 'description' => null, 'status' => EpicStatus::Active]);

    Livewire::test('pages::epics.index')
        ->set('search', 'alpha')
        ->assertDontSee('Beta')
        ->set('search', '')
        ->assertSee('Alpha')
        ->assertSee('Beta');
});

test('the search works together with the status filter', function () {
    Epic::factory()->create(['name' => 'Alpha active', 'description' => null, 'status' => EpicStatus::Active]);
    Epic::factory()->create(['name' => 'Alpha archived', 'description' => null, 'status' => EpicStatus::Archived]);

    Livewire::test('pages::epics.index')
        ->set('search', 'alpha')
        ->assertSee('Alpha active')
        ->assertDontSee('Alpha archived')
        ->set('filterStatuses', [])
        ->assertSee('Alpha archived');
});

test('a search without results says so instead of asking to create the first epic', function () {
    Epic::factory()->create(['name' => 'Alpha', 'status' => EpicStatus::Active]);

    Livewire::test('pages::epics.index')
        ->set('search', 'nothing like this')
        ->assertSee('No epics match your search')
        ->assertDontSee('Create your first epic');
});

test('the epics page has a search field that the slash shortcut focuses', function () {
    Livewire::test('pages::epics.index')
        ->assertSeeHtml('data-search-input');

    $shortcuts = file_get_contents(public_path('js/shortcuts.js'));

    expect($shortcuts)
        ->toContain("e.key === '/'")
        ->toContain('data-search-input')
        ->toContain('Search epics');
});
