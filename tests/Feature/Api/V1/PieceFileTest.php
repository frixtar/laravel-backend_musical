<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Enums\PieceStatus;
use App\Enums\RoleName;
use App\Models\Piece;
use App\Models\PieceFile;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PieceFileTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * PDF mínimo: el MIME se detecta por contenido (finfo), no por el nombre.
     */
    private const PDF_BYTES = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        config(['biblioteca.files.disk' => 'local']);
        Storage::fake('local');
    }

    private function userWithRole(RoleName $role): User
    {
        return User::factory()->withRole($role)->create();
    }

    private function makePiece(User $creator, PieceStatus $status = PieceStatus::Draft): Piece
    {
        $piece = new Piece(['title' => 'Pieza con archivos']);
        $piece->created_by = $creator->id;
        $piece->status = $status;
        $piece->save();

        return $piece;
    }

    /**
     * Archivo real en disco (no UploadedFile::fake(), que deduce el MIME por la
     * extensión): así se ejercita la detección por contenido como en producción.
     */
    private function uploadedFile(string $name, string $contents): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($path, $contents);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function pdf(string $name = 'Partitura.pdf'): UploadedFile
    {
        return $this->uploadedFile($name, self::PDF_BYTES);
    }

    private function withFreshToken(string $token): static
    {
        // El guard de Sanctum recuerda al usuario entre peticiones del mismo test.
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return TestResponse<JsonResponse>
     */
    private function upload(Piece $piece, array $overrides = []): TestResponse
    {
        return $this->post("/api/v1/pieces/{$piece->uuid}/files", array_merge([
            'file' => $this->pdf(),
            'file_type' => 'score',
            'label' => 'Partitura general',
        ], $overrides), ['Accept' => 'application/json']);
    }

    private function storeFile(Piece $piece, User $uploader, bool $isPublic): PieceFile
    {
        Storage::disk('local')->put("pieces/{$piece->uuid}/archivo.pdf", self::PDF_BYTES);

        $file = new PieceFile([
            'file_type' => 'score',
            'label' => 'Partitura Completa',
            'disk' => 'local',
            'file_path' => "pieces/{$piece->uuid}/archivo.pdf",
            'mime_type' => 'application/pdf',
            'file_size_bytes' => strlen(self::PDF_BYTES),
            'is_public' => $isPublic,
        ]);
        $file->piece_id = $piece->id;
        $file->uploaded_by = $uploader->id;
        $file->save();

        return $file;
    }

    public function test_owner_uploads_file_to_configured_disk(): void
    {
        $owner = $this->userWithRole(RoleName::Collaborator);
        $piece = $this->makePiece($owner);
        Sanctum::actingAs($owner);

        $response = $this->upload($piece, ['is_public' => '0'])->assertCreated();

        $response->assertJsonPath('data.file_type', 'score')
            ->assertJsonPath('data.label', 'Partitura general')
            ->assertJsonPath('data.mime_type', 'application/pdf')
            ->assertJsonPath('data.is_public', false)
            ->assertJsonMissingPath('data.file_path')
            ->assertJsonMissingPath('data.disk');

        $file = PieceFile::findOrFail($response->json('data.id'));

        $this->assertSame('local', $file->disk);
        $this->assertSame($owner->id, $file->uploaded_by);
        $this->assertSame(strlen(self::PDF_BYTES), $file->file_size_bytes);
        $this->assertStringStartsWith("pieces/{$piece->uuid}/", $file->file_path);
        $this->assertStringNotContainsString('Partitura', $file->file_path);
        Storage::disk('local')->assertExists($file->file_path);
    }

    /**
     * Regresión: una pieza no acumula archivos sin límite; el rechazo no deja ni
     * fila ni archivo en disco.
     */
    public function test_upload_respects_per_piece_file_limit(): void
    {
        config(['biblioteca.files.max_per_piece' => 2]);
        $owner = $this->userWithRole(RoleName::Collaborator);
        $piece = $this->makePiece($owner);
        Sanctum::actingAs($owner);

        $this->upload($piece)->assertCreated();
        $this->upload($piece)->assertCreated();
        $this->upload($piece)->assertUnprocessable()->assertJsonValidationErrors(['file']);

        $this->assertSame(2, PieceFile::query()->where('piece_id', $piece->id)->count());
        $this->assertCount(2, Storage::disk('local')->files("pieces/{$piece->uuid}"));
    }

    /**
     * Regresión: el total subido por un usuario tiene tope, sumando también los
     * archivos de sus otras piezas (aunque estén borradas: se conservan).
     */
    public function test_upload_respects_per_user_storage_quota(): void
    {
        config(['biblioteca.files.quota_mb_per_user' => 1]);
        $owner = $this->userWithRole(RoleName::Collaborator);
        $other = $this->makePiece($owner);
        $this->storeFile($other, $owner, false)
            ->forceFill(['file_size_bytes' => 1024 * 1024 - 10])
            ->save();
        $other->delete();
        $piece = $this->makePiece($owner);
        Sanctum::actingAs($owner);

        $this->upload($piece)->assertUnprocessable()->assertJsonValidationErrors(['file']);

        $this->assertSame(0, PieceFile::query()->where('piece_id', $piece->id)->count());
        $this->assertSame([], Storage::disk('local')->files("pieces/{$piece->uuid}"));

        // Otro usuario no se ve afectado por la cuota ajena.
        $colleague = $this->userWithRole(RoleName::Collaborator);
        Sanctum::actingAs($colleague);
        $this->upload($this->makePiece($colleague))->assertCreated();
    }

    public function test_upload_is_authorized_like_update(): void
    {
        $owner = $this->userWithRole(RoleName::Collaborator);
        $published = $this->makePiece($owner, PieceStatus::Published);

        Sanctum::actingAs($this->userWithRole(RoleName::Collaborator));
        $this->upload($this->makePiece($owner))->assertForbidden();

        Sanctum::actingAs($owner);
        $this->upload($published)->assertForbidden();

        Sanctum::actingAs($this->userWithRole(RoleName::Librarian));
        $this->upload($published)->assertCreated();
    }

    public function test_upload_rejects_wrong_type_or_spoofed_content(): void
    {
        $owner = $this->userWithRole(RoleName::Collaborator);
        $piece = $this->makePiece($owner);
        Sanctum::actingAs($owner);

        $this->upload($piece, ['file_type' => 'audio'])->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->upload($piece, ['file' => $this->uploadedFile('falso.pdf', "<?php echo 'no soy un PDF';\n")])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
        $this->upload($piece, ['file_type' => 'ejecutable', 'label' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file_type', 'label']);

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_public_file_of_published_piece_downloads_without_auth(): void
    {
        $owner = $this->userWithRole(RoleName::Librarian);
        $piece = $this->makePiece($owner, PieceStatus::Published);
        $file = $this->storeFile($piece, $owner, true);

        $url = $this->getJson("/api/v1/pieces/{$piece->uuid}/files/{$file->id}/download")
            ->assertOk()
            ->assertJsonStructure(['data' => ['url', 'expires_at']])
            ->json('data.url');

        $this->assertStringContainsString('signature=', $url);

        $stream = $this->get($url)->assertOk();
        $stream->assertDownload('partitura-completa.pdf');
        $this->assertSame(self::PDF_BYTES, $stream->streamedContent());
    }

    public function test_private_or_unpublished_files_require_authorized_user(): void
    {
        $owner = $this->userWithRole(RoleName::Collaborator);
        $draft = $this->makePiece($owner);
        $published = $this->makePiece($owner, PieceStatus::Published);
        $draftFile = $this->storeFile($draft, $owner, true);
        $privateFile = $this->storeFile($published, $owner, false);

        $this->getJson("/api/v1/pieces/{$draft->uuid}/files/{$draftFile->id}/download")->assertUnauthorized();
        $this->getJson("/api/v1/pieces/{$published->uuid}/files/{$privateFile->id}/download")->assertUnauthorized();

        $readerToken = $this->userWithRole(RoleName::Reader)->createToken('t')->plainTextToken;
        $this->withFreshToken($readerToken)
            ->getJson("/api/v1/pieces/{$draft->uuid}/files/{$draftFile->id}/download")
            ->assertForbidden();
        $this->withFreshToken($readerToken)
            ->getJson("/api/v1/pieces/{$published->uuid}/files/{$privateFile->id}/download")
            ->assertOk();

        $ownerToken = $owner->createToken('t')->plainTextToken;
        $this->withFreshToken($ownerToken)
            ->getJson("/api/v1/pieces/{$draft->uuid}/files/{$draftFile->id}/download")
            ->assertOk();
    }

    public function test_inactive_account_token_is_treated_as_anonymous(): void
    {
        $owner = $this->userWithRole(RoleName::Collaborator);
        $draft = $this->makePiece($owner);
        $file = $this->storeFile($draft, $owner, false);
        $token = $owner->createToken('t')->plainTextToken;
        $owner->forceFill(['is_active' => false])->save();

        $this->withFreshToken($token)
            ->getJson("/api/v1/pieces/{$draft->uuid}/files/{$file->id}/download")
            ->assertUnauthorized();
    }

    public function test_file_must_belong_to_piece(): void
    {
        $owner = $this->userWithRole(RoleName::Librarian);
        $pieceA = $this->makePiece($owner, PieceStatus::Published);
        $pieceB = $this->makePiece($owner, PieceStatus::Published);
        $fileOfB = $this->storeFile($pieceB, $owner, true);

        $this->getJson("/api/v1/pieces/{$pieceA->uuid}/files/{$fileOfB->id}/download")->assertNotFound();
    }

    public function test_stream_requires_valid_signature(): void
    {
        $owner = $this->userWithRole(RoleName::Librarian);
        $piece = $this->makePiece($owner, PieceStatus::Published);
        $file = $this->storeFile($piece, $owner, true);

        $this->get("/api/v1/files/{$file->id}/stream")->assertForbidden();

        $url = $this->getJson("/api/v1/pieces/{$piece->uuid}/files/{$file->id}/download")->json('data.url');
        $this->get($url.'x')->assertForbidden();

        $this->travel(11)->minutes();
        $this->get($url)->assertForbidden();
    }

    public function test_s3_disk_returns_provider_temporary_url(): void
    {
        config(['filesystems.disks.r2' => ['driver' => 's3', 'bucket' => 'test']]);
        $fake = Storage::fake('r2');
        $fake->buildTemporaryUrlsUsing(
            fn (string $path, \DateTimeInterface $expiration): string => 'https://r2.example.test/'.$path.'?expires='.$expiration->getTimestamp(),
        );

        $owner = $this->userWithRole(RoleName::Librarian);
        $piece = $this->makePiece($owner, PieceStatus::Published);
        $file = $this->storeFile($piece, $owner, true);
        $file->disk = 'r2';
        $file->save();

        $this->getJson("/api/v1/pieces/{$piece->uuid}/files/{$file->id}/download")
            ->assertOk()
            ->assertJsonPath('data.url', fn (string $url): bool => str_starts_with($url, "https://r2.example.test/pieces/{$piece->uuid}/"));
    }

    public function test_piece_detail_lists_files_with_download_url(): void
    {
        $owner = $this->userWithRole(RoleName::Librarian);
        $piece = $this->makePiece($owner, PieceStatus::Published);
        $file = $this->storeFile($piece, $owner, true);
        Sanctum::actingAs($owner);

        $this->getJson("/api/v1/pieces/{$piece->uuid}")
            ->assertOk()
            ->assertJsonPath('data.files.0.id', $file->id)
            ->assertJsonPath('data.files.0.download_url', route('api.v1.pieces.files.download', [
                'piece' => $piece->uuid,
                'file' => $file->id,
            ]));
    }
}
