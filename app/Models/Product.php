<?php

namespace App\Models;

use App\Http\Controllers\HomeController;
use App\Support\MediaStorage;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Product extends Model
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
        'store_id',
        'category_id',
        'name',
        'slug',
        'description',
        'price',
        'stock',
        'image',
        'is_active',
        'views',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'stock' => 'integer',
            'is_active' => 'boolean',
            'views' => 'integer',
        ];
    }

    /**
     * Ensure stored relative image paths always resolve to a browser-loadable URL.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function image(): Attribute
    {
        return Attribute::get(
            fn (?string $value): ?string => MediaStorage::publicUrl($value),
        );
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function fishDetail(): HasOne
    {
        return $this->hasOne(FishDetail::class);
    }

    public function cartItems(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }
}
