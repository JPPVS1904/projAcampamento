<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\Category;

class Activity extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
    'image',
    'place',
    'year',
    'start_date',
    'duration_days',
    'total_vacancies',
    'category_id',
    'activitable_type',
    'activitable_id'
    ];

    public function activitable()
    {
        return $this->morphTo();
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function preRegistrations()
    {
        return $this->hasMany(PreRegistration::class);
    }

    public function sectors()
    {
        return $this->belongsToMany(Sector::class, 'activity_sectors')
            ->withPivot('id', 'base_vacancies', 'raffle_vacancies')
            ->withTimestamps();
    }
}
