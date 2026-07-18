<?php

use App\Models\ContactMessage;
use App\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('renders the marketing landing page with features and pricing', function () {
    Plan::factory()->create(['name' => 'Pro', 'slug' => 'pro', 'price_monthly' => 199900]);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Scan')
        ->assertSee('QR ordering')
        ->assertSee('Kitchen Display')
        ->assertSee('Pricing')
        ->assertSee('Pro')
        ->assertSee('Talk to us'); // contact section
});

it('captures a contact-form lead', function () {
    $this->post(route('contact'), [
        'name' => 'Aarav',
        'email' => 'aarav@spice.test',
        'restaurant_name' => 'Spice Route',
        'message' => 'We have 12 tables and want QR ordering.',
    ])->assertRedirect();

    expect(ContactMessage::where('email', 'aarav@spice.test')->first())
        ->not->toBeNull()
        ->restaurant_name->toBe('Spice Route');
});

it('validates the contact form', function () {
    $this->from(route('home'))->post(route('contact'), ['name' => '', 'email' => 'nope', 'message' => ''])
        ->assertSessionHasErrors(['name', 'email', 'message']);

    expect(ContactMessage::count())->toBe(0);
});
