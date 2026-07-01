<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['payment_id', 'pix_id', 'pix_code', 'qr_code_image', 'receivable_value', 'paggpix_fee_percentage', 'paggpix_fee_value'])]
class PixTransaction extends Model
{
    /** @use HasFactory<\Database\Factories\PixTransactionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'receivable_value' => 'decimal:2',
            'paggpix_fee_percentage' => 'decimal:2',
            'paggpix_fee_value' => 'decimal:2',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
