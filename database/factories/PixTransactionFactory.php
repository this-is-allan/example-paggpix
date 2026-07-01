<?php

namespace Database\Factories;

use App\Models\Payment;
use App\Models\PixTransaction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PixTransaction>
 */
class PixTransactionFactory extends Factory
{
    protected $model = PixTransaction::class;

    public function definition(): array
    {
        return [
            'payment_id' => Payment::factory(),
            'pix_id' => fake()->uuid(),
            'pix_code' => bin2hex(random_bytes(32)),
            'qr_code_image' => base64_encode(random_bytes(100)),
            'receivable_value' => fake()->randomFloat(2, 10, 1000),
            'paggpix_fee_percentage' => fake()->randomFloat(2, 1, 5),
            'paggpix_fee_value' => fake()->randomFloat(2, 1, 50),
        ];
    }
}
