<?php

use App\Mail\Notice;
use App\Models\Provider;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\Geo;
use App\Support\Notifications;
use Illuminate\Support\Facades\Mail;

function moveRequest(array $over = []): ServiceRequest
{
    $customer = User::factory()->create(['role' => 'Customer']);

    return ServiceRequest::create(array_merge([
        'user_id' => $customer->id, 'customer_name' => $customer->name, 'services_needed' => 'Moving',
        'moving_from' => 'Claremont, Cape Town', 'moving_to' => 'Bellville, Cape Town', 'move_date' => now()->addDays(5)->toDateString(),
        'date_flexibility' => 'Exact date', 'item_size' => '2 bedroom', 'access_pickup' => 'Ground floor', 'access_delivery' => 'Ground floor',
        'status' => 'Active',
    ], $over));
}

function mover(string $email, string $status): Provider
{
    $user = User::factory()->create(['role' => 'Provider', 'email' => $email]);

    return Provider::create(['email' => $email, 'name' => 'Mover', 'user_id' => $user->id, 'verification_status' => $status]);
}

test('every verified mover is emailed about a new request, wherever they are based', function () {
    Mail::fake();
    mover('a@example.com', 'Verified');
    mover('b@example.com', 'Verified');
    mover('pending@example.com', 'Pending');

    Notifications::newRequest(moveRequest());

    Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('a@example.com') && str_contains($m->subjectLine, 'moving request'));
    Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('b@example.com'));
    Mail::assertNotSent(Notice::class, fn ($m) => $m->hasTo('pending@example.com'));
});

test('a verified mover with no base location still sees open requests and can quote', function () {
    $provider = mover('c@example.com', 'Verified');
    $request = moveRequest();

    expect(Geo::openRequestsFor($provider)->pluck('id')->all())->toContain($request->id);
    expect(Geo::requestInArea($provider, $request))->toBeTrue();
});

test('requests a mover already quoted are not listed again', function () {
    $provider = mover('d@example.com', 'Verified');
    $request = moveRequest();

    expect(Geo::openRequestsFor($provider, [$request->id]))->toBeEmpty();
});

test('drafts are not shown to movers', function () {
    $provider = mover('e@example.com', 'Verified');
    moveRequest(['status' => 'Draft']);

    expect(Geo::openRequestsFor($provider))->toBeEmpty();
});
