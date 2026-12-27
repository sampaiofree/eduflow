<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LicensingOffer extends Model
{
    use HasFactory;

    public const array DEFAULT_RECOVERY_POLICY = ['enabled' => true, 'days' => 10, 'limit' => 1, 'free' => false, 'block_certificate' => true, 'timezone' => 'America/Sao_Paulo'];

    protected $attributes = ['enabled' => false, 'selection_mode' => 'all', 'revision' => 1];

    protected function casts(): array
    {
        return ['commercial_template' => 'array', 'enabled' => 'boolean', 'recovery_policy' => 'array', 'revision' => 'integer'];
    }

    public function sourceCourse(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'source_course_id');
    }

    public function producer(): BelongsTo
    {
        return $this->belongsTo(School::class, 'producer_school_id');
    }

    public function packages(): HasMany
    {
        return $this->hasMany(LicensingPackage::class, 'offer_id')->where('global_credits', false);
    }

    public function licenses(): HasMany
    {
        return $this->hasMany(SchoolLicense::class, 'offer_id');
    }
}
