<?php

use App\Mail\Notice;
use App\Models\Provider;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\Notifications;
use Illuminate\Support\Facades\Mail;

function moveRequest(array $over = []): ServiceRequest
{
    $customer = User::factory()->create(['role' => 'Customer']);

    return ServiceRequest::create(array_merge([
        'user_id' => $customer->id, 'customer_name' => $customer->name, 'services_needed' => 'Moving',
        'moving_from' => 'Claremont, Cape Town', 'moving_to' => 'Bellville, Cape Town', 'move_date' => now()->addDays(5)->toDateString(),
        'date_flexibility' => 'Exact date', 'item_size' => '2 bedroom', 'access_pickup' => 'Ground floor', 'access_delivery' => 'Ground floor',
        'status' => 'Active', 'pickup_lat' => -33.98, 'pickup_lng' => 18.47,
    ], $over));
}

function moverAt(string $email, string $status, float $lat, float $lng): Provider
{
    $user = User::factory()->create(['role' => 'Provider', 'email' => $email]);

    return Provider::create(['email' => $email, 'name' => 'Mover', 'user_id' => $user->id, 'verification_status' => $status,
        'base_lat' => $lat, 'base_lng' => $lng, 'service_radius_km' => 30]);
}

test('verified movers whose area covers the pickup are emailed', function () {
    Mail::fake();
    moverAt('near@example.com', 'Verified', -33.95, 18.50);   // a few km away
    moverAt('far@example.com', 'Verified', -25.75, 28.19);    // Pretoria
    moverAt('pending@example.com', 'Pending', -33.95, 18.50); // not verified yet

    Notifications::newRequest(moveRequest());

    Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('near@example.com') && str_contains($m->subjectLine, 'moving request'));
    Mail::assertNotSent(Notice::class, fn ($m) => $m->hasTo('far@example.com'));
    Mail::assertNotSent(Notice::class, fn ($m) => $m->hasTo('pending@example.com'));
});

test('a request without a location emails nobody and does not fail', function () {
    Mail::fake();
    moverAt('near@example.com', 'Verified', -33.95, 18.50);

    Notifications::newRequest(moveRequest(['pickup_lat' => null, 'pickup_lng' => null]));

    Mail::assertNothingSent();
});
