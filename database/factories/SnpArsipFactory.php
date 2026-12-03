<?php

namespace Database\Factories;

use App\Models\SnpArsip;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<SnpArsip> */
class SnpArsipFactory extends Factory
{
    public function definition(): array
    {
        return [
            'uuid' => Str::uuid()->toString(),
            'nomor_surat' => fake()->unique()->bothify('###/SNP/####'),
            'tanggal_surat' => '2022-06-29',
            'perihal_surat' => fake()->sentence(),
            'butir' => [],
            'putaran' => [['key' => Str::uuid()->toString(), 'nomor_putaran' => 0, 'riwayat' => []]],
            'berkas' => [],
            'created_by' => User::factory(),
            'updated_by' => fn (array $attributes): int => $attributes['created_by'],
        ];
    }
}
