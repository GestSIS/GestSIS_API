<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ImputationJustificatifTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // Vrai disque (le logo de remplacement y est versionné), SIS sans dossier logo
        config(['database.dbs' => ['sis_sans_logo']]);
    }

    public function testJustificatifIndividuelTelechargeUnPdf()
    {
        $response = $this->get('/api/v2/exercices-comptable/1/comptes/4/justificatif', ['Sis-Key' => 'sis_sans_logo']);

        $response->assertStatus(200);
        $response->assertDownload('justificatif_individuel.pdf');
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->streamedContent());
    }

    public function testJustificatifIndividuelRefuseSiCompteIntrouvable()
    {
        $response = $this->getJson('/api/v2/exercices-comptable/1/comptes/999999/justificatif', ['Sis-Key' => 'sis_sans_logo']);

        $response->assertStatus(422);
    }

    public function testJustificatifCompletTelechargeUnPdf()
    {
        $response = $this->get('/api/v2/exercices-comptable/1/justificatif', ['Sis-Key' => 'sis_sans_logo']);

        $response->assertStatus(200);
        $response->assertDownload('justificatif_complet.pdf');
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->streamedContent());
    }
}
