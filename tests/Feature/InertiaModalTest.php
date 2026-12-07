<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia as Assert;
use InertiaUI\Modal\Modal;

use function Pest\Laravel\get;

it('serves modal pages through the application web middleware', function () {
    Route::middleware('web')->get('/_tests/modal', fn (): Modal => Inertia::modal('auth/login', [
        'canResetPassword' => false,
    ])->baseRoute('home'));

    $response = get('/_tests/modal')
        ->assertSuccessful()
        ->assertModal('auth/login', '/')
        ->assertInertia(fn (Assert $page) => $page
            ->where('canResetPassword', false)
            ->has('ziggy')
            ->has('errors'));

    get('/_tests/modal', [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => $response->viewData('page')['version'],
    ])
        ->assertSuccessful()
        ->assertJsonPath('component', 'auth/login')
        ->assertJsonPath('props.canResetPassword', false)
        ->assertJsonPath('props._inertiaui_modal.baseUrl', '/')
        ->assertJsonStructure(['props' => ['ziggy', 'errors']]);
});
