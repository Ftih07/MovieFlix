<?php

namespace App\Models;

use App\Models\Concerns\GuardsDeletion;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProductCategory extends Model
{
    use GuardsDeletion, HasFactory;

    protected $fillable = ['name'];

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function deletionProblem(): ?string
    {
        return $this->products()->whereHas('bookingProducts')->exists()
            ? 'Kategori ini berisi produk yang sudah pernah dibeli, jadi tidak bisa dihapus.'
            : null;
    }
}
