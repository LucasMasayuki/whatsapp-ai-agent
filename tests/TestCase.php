<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'whatsapp.verify_token' => 'test-verify-token',
            'whatsapp.app_secret' => 'test-app-secret',
            'whatsapp.access_token' => 'test-access-token',
            'whatsapp.phone_number_id' => '1234567890',
            'whatsapp.graph_url' => 'https://graph.facebook.com',
            'whatsapp.graph_version' => 'v23.0',
            'admin.api_token' => 'test-admin-token',
        ]);
    }
}
