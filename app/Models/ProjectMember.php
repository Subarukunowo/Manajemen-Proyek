<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $project_id
 * @property int $user_id
 * @property string $peran
 * @property Carbon|null $tanggal_bergabung
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class ProjectMember extends Model
{
    protected $table = 'project_members';

    protected $fillable = [
        'project_id', 'user_id', 'peran', 'tanggal_bergabung',
    ];

    protected $casts = [
        'tanggal_bergabung' => 'date',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
