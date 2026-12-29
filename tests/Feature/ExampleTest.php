<?php

namespace Tests\Feature;

use App\Http\Controllers\clients\HomeController;
use App\Http\Controllers\clients\LoginGoogleController;
use App\Models\clients\Home;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_health_endpoint_and_psr4_client_classes_resolve(): void
    {
        $response = $this->get('/up');
        $response->assertStatus(200);

        $this->assertTrue(class_exists(Home::class));
        $this->assertTrue(class_exists(HomeController::class));
        $this->assertTrue(class_exists(LoginGoogleController::class));
    }
}
