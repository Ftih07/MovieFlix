<?php

namespace App\Models;

use App\Models\Concerns\GuardsDeletion;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use GuardsDeletion, HasFactory;

    protected $fillable = [
        'product_category_id',
        'name',
        'image',
        'price',
        'description'
    ];

    public function category()
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id');
    }

    public function bookingProducts()
    {
        return $this->hasMany(BookingProduct::class);
    }

    public function deletionProblem(): ?string
    {
        return $this->bookingProducts()->exists()
            ? 'Produk ini sudah pernah dibeli, jadi tidak bisa dihapus.'
            : null;
    }
}
