<?php

namespace Database\Seeders;

use App\Models\Rayon;
use App\Models\RayonGroup;
use Illuminate\Database\Seeder;

class RayonGroupSeeder extends Seeder
{
    public function run(): void
    {
        Rayon::query()->orderBy('name')->get()->each(function (Rayon $rayon) {
            $groupName = $this->deriveGroupName($rayon->name);

            if ($groupName === null) {
                return;
            }

            $group = RayonGroup::query()->firstOrCreate(['name' => $groupName]);

            if ($rayon->rayon_group_id !== $group->id) {
                $rayon->update(['rayon_group_id' => $group->id]);
            }
        });
    }

    private function deriveGroupName(string $name): ?string
    {
        $normalized = preg_replace('/^Rayon\s+/i', '', trim($name));

        if ($normalized === null || preg_match('/^(.*\S)\s+\d+$/', $normalized, $matches) !== 1) {
            return null;
        }

        $groupName = trim($matches[1]);

        return $groupName !== '' ? $groupName : null;
    }
}
