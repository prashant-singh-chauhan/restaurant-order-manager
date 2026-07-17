<?php

use Illuminate\Support\Facades\Blade;

it('renders the staff layout with the brand theme and a theme switcher', function () {
    $html = Blade::render('<x-layouts.staff heading="Reception">Board</x-layouts.staff>');

    expect($html)
        ->toContain('data-theme="dinesync"')
        ->toContain('Reception')
        ->toContain('Board')
        ->toContain('drawer')
        ->toContain('name="theme-dropdown"');
});

it('renders the guest layout locked to the brand theme without a theme switcher', function () {
    $html = Blade::render('<x-layouts.guest title="Menu">Dishes</x-layouts.guest>');

    expect($html)
        ->toContain('data-theme="dinesync"')
        ->toContain('Dishes')
        ->not->toContain('name="theme-dropdown"');
});

it('does not offer a theme switcher on the welcome page', function () {
    $this->get('/')
        ->assertOk()
        ->assertDontSee('theme-dropdown', escape: false);
});
