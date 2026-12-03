<?php

namespace App\Models;

use App\Http\Controllers\HomeController;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::saved(static function (): void {
            HomeController::flushCatalogCache();
        });

        static::deleted(static function (): void {
            HomeController::flushCatalogCache();
        });
    }

    protected $fillable = [
        'name',
        'slug',
        'description',
        'icon',
    ];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
