<?php

namespace Tests\Feature;

use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * La lista de Archivos (usuarios no clínicos) busca en el servidor (recorrido 2026-11-28): antes
 * filtraba en el navegador solo las 15 filas de la primera página. Datos ficticios.
 */
class StoredFileListSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        // Sin organización: no tiene acceso clínico, así que /v2/files no lo manda a la biblioteca del médico.
        $this->user = User::factory()->create(['current_organization_id' => null, 'is_onboarding_complete' => true]);
    }

    private function file(User $owner, string $name, int $daysAgo): StoredFile
    {
        $file = StoredFile::create([
            'uploaded_by_user_id' => $owner->id, 'disk' => 'local', 'path' => 'uploads/'.uniqid().'.pdf',
            'original_name' => $name, 'mime_type' => 'application/pdf', 'size_bytes' => 10,
        ]);
        $file->forceFill(['created_at' => now()->subDays($daysAgo)])->saveQuietly();

        return $file;
    }

    private function seedTwoPages(): StoredFile
    {
        for ($i = 1; $i <= 15; $i++) {
            $this->file($this->user, "relleno-$i.pdf", $i);
        }

        return $this->file($this->user, 'constancia-ficticia-unica.pdf', 90);
    }

    public function test_un_nombre_que_solo_esta_en_la_pagina_dos_aparece(): void
    {
        $old = $this->seedTwoPages();

        $this->actingAs($this->user)->get(route('v2.files.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('V2/Files/Index')
                ->where('files.total', 16)
                ->where('files.data', fn ($rows) => ! collect($rows)->pluck('id')->contains($old->id)));

        $this->actingAs($this->user)->get(route('v2.files.index', ['search' => 'ficticia-unica']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.search', 'ficticia-unica')
                ->where('files.total', 1)
                ->where('files.data.0.id', $old->id));
    }

    public function test_la_paginacion_conserva_el_termino(): void
    {
        for ($i = 1; $i <= 16; $i++) {
            $this->file($this->user, "estudio-ficticio-$i.pdf", $i);
        }

        $this->actingAs($this->user)->get(route('v2.files.index', ['search' => 'estudio-ficticio']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('files.last_page', 2)
                ->where('files.next_page_url', fn ($url) => str_contains((string) $url, 'search=estudio-ficticio')));
    }

    public function test_un_usuario_no_ve_archivos_de_otro(): void
    {
        $this->seedTwoPages();
        $other = User::factory()->create(['current_organization_id' => null]);
        $foreign = $this->file($other, 'constancia-ficticia-unica-ajena.pdf', 0);

        $this->actingAs($this->user)->get(route('v2.files.index', ['search' => 'ficticia-unica']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('files.total', 1)
                ->where('files.data', fn ($rows) => ! collect($rows)->pluck('id')->contains($foreign->id)));
    }

    public function test_el_guion_bajo_se_busca_literal(): void
    {
        $this->file($this->user, 'informeXficticio.pdf', 1);
        $literal = $this->file($this->user, 'informe_ficticio.pdf', 2);

        $this->actingAs($this->user)->get(route('v2.files.index', ['search' => 'informe_ficticio']))
            ->assertInertia(fn (Assert $page) => $page->where('files.total', 1)->where('files.data.0.id', $literal->id));
    }
}
