<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PermissionName;
use App\Enums\PieceStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $uuid
 * @property string $title
 * @property string|null $subtitle
 * @property string|null $catalog_number
 * @property int|null $composition_year
 * @property string|null $musical_key
 * @property int|null $duration_seconds
 * @property string|null $difficulty_level
 * @property PieceStatus $status
 * @property array<string, mixed> $metadata
 * @property int|null $genre_id
 * @property int $created_by
 * @property int|null $approved_by
 * @property Carbon|null $deleted_at
 */
class Piece extends Model
{
    use HasUuids, SoftDeletes;

    protected $table = 'pieces';

    /**
     * status, created_by y approved_by quedan fuera a propósito: los fija la
     * lógica de negocio (Actions) para que un cliente no pueda autoaprobarse
     * ni atribuirse piezas ajenas. search_vector lo mantiene la base de datos.
     *
     * @var list<string>
     */
    protected $fillable = [
        'title',
        'subtitle',
        'catalog_number',
        'composition_year',
        'musical_key',
        'duration_seconds',
        'difficulty_level',
        'metadata',
        'genre_id',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'search_vector',
    ];

    /**
     * Valores por defecto alineados con el changelog
     * (status DEFAULT 'draft', metadata DEFAULT '{}'::jsonb).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
        'metadata' => '{}',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PieceStatus::class,
            'metadata' => 'array',
            'composition_year' => 'integer',
            'duration_seconds' => 'integer',
            'genre_id' => 'integer',
            'created_by' => 'integer',
            'approved_by' => 'integer',
        ];
    }

    /**
     * Estados en los que el autor (permiso *-own) todavía puede editar o eliminar la pieza.
     *
     * @return list<PieceStatus>
     */
    public static function ownerEditableStatuses(): array
    {
        return [PieceStatus::Draft, PieceStatus::PendingReview];
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->created_by === $user->id;
    }

    /**
     * Piezas que el usuario puede ver: las publicadas, las suyas y, si revisa o
     * edita cualquier pieza (piece:update-any / piece:approve), todas.
     * Debe mantenerse alineado con PiecePolicy::view().
     *
     * @param  Builder<Piece>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        if (! $user->checkPermissionTo(PermissionName::PieceView->value)) {
            $query->whereRaw('1 = 0');

            return;
        }

        if ($user->hasAnyPermission([PermissionName::PieceUpdateAny->value, PermissionName::PieceApprove->value])) {
            return;
        }

        $query->where(function (Builder $visible) use ($user): void {
            $visible->where('status', PieceStatus::Published->value)
                ->orWhere('created_by', $user->id);
        });
    }

    /**
     * La columna uuid se genera en la aplicación; el id BIGSERIAL sigue siendo la PK.
     *
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * @return BelongsTo<Genre, $this>
     */
    public function genre(): BelongsTo
    {
        return $this->belongsTo(Genre::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return HasMany<PieceFile, $this>
     */
    public function files(): HasMany
    {
        // chaperone(): cada archivo cargado recibe esta pieza como relación inversa sin consultas extra.
        return $this->hasMany(PieceFile::class)->chaperone();
    }

    /**
     * @return BelongsToMany<Composer, $this>
     */
    public function composers(): BelongsToMany
    {
        return $this->belongsToMany(Composer::class, 'composer_piece')
            ->withPivot('contribution_role');
    }

    /**
     * @return BelongsToMany<Instrument, $this, InstrumentPiece>
     */
    public function instruments(): BelongsToMany
    {
        return $this->belongsToMany(Instrument::class, 'instrument_piece')
            ->using(InstrumentPiece::class)
            ->withPivot('quantity', 'is_solo');
    }

    /**
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'piece_tag');
    }
}
