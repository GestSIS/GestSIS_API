<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SisStockageTousTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['database.dbs' => ['hs', 'test']]);
    }

    public function testSisStockageTousReturnsFilesAndBytesPerCategory()
    {
        // Préparation
        Storage::put('photos/hs/1.jpg', str_repeat('a', 10));
        Storage::put('photos/hs/2.png', str_repeat('a', 20));
        Storage::put('documents/hs/controles_medicaux/controle.pdf', str_repeat('a', 100));
        Storage::put('documents/hs/excuses/excuse.pdf', str_repeat('a', 200));
        Storage::put('documents/hs/excuses/2025/excuse.pdf', str_repeat('a', 300));
        Storage::put('documents/hs/logo/logo.png', str_repeat('a', 5));
        Storage::put('documents/test/excuses/excuse.pdf', str_repeat('a', 7));

        // TEST
        $response = $this->json('GET', '/api/v2/sis-stockage-tous');

        $response
            ->assertStatus(200)
            ->assertExactJson([
                'data' => [
                    'hs' => [
                        'photos' => ['files' => 2, 'bytes' => 30],
                        'controles_medicaux' => ['files' => 1, 'bytes' => 100],
                        'excuses' => ['files' => 2, 'bytes' => 500],
                        'logo' => ['files' => 1, 'bytes' => 5],
                        'autres' => ['files' => 0, 'bytes' => 0],
                    ],
                    'test' => [
                        'photos' => ['files' => 0, 'bytes' => 0],
                        'controles_medicaux' => ['files' => 0, 'bytes' => 0],
                        'excuses' => ['files' => 1, 'bytes' => 7],
                        'logo' => ['files' => 0, 'bytes' => 0],
                        'autres' => ['files' => 0, 'bytes' => 0],
                    ],
                ]
            ]);
    }

    public function testSisStockageTousCountsUnknownDocumentsAsAutres()
    {
        // Préparation
        Storage::put('documents/hs/ancien.pdf', str_repeat('a', 40));
        Storage::put('documents/hs/inconnu/fichier.pdf', str_repeat('a', 60));

        // TEST
        $response = $this->json('GET', '/api/v2/sis-stockage-tous');

        $response
            ->assertStatus(200)
            ->assertJsonPath('data.hs.autres', ['files' => 2, 'bytes' => 100]);
    }
}
