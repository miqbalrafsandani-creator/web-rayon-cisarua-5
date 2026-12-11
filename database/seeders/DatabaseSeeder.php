<?php

namespace Database\Seeders;

use App\Models\DutySchedule;
use App\Models\Event;
use App\Models\Rayon;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $rayon = Rayon::query()->where('code', 'cisarua-5')->firstOrFail();

        $admin = User::updateOrCreate(
            ['email' => 'admin@gmail.com'],
            [
                'name' => 'Admin Rayon Cisarua 5',
                'nis' => null,
                'rayon_id' => $rayon->id,
                'password' => Hash::make('admin12345'),
            ],
        );
        $admin->forceFill(['role' => 'admin'])->save();

        $studentUser = User::updateOrCreate(
            ['nis' => 'siswa001'],
            [
                'name' => 'Siswa Contoh',
                'email' => 'siswa001@gmail.com',
                'rayon_id' => $rayon->id,
                'password' => Hash::make('siswa12345'),
            ],
        );
        $studentUser->forceFill(['role' => 'student'])->save();

        $studentData = [
            'rayon_id' => $rayon->id,
            'user_id' => $studentUser->id,
            'full_name' => 'Siswa Contoh',
            'class_level' => 'XI',
            'rombel' => 'PPLG XI-1',
            'major' => 'PPLG',
            'phone' => '081234567890',
        ];

        $sampleStudent = Student::query()
            ->where('nis', 'siswa001')
            ->orWhere('user_id', $studentUser->id)
            ->first();

        if ($sampleStudent) {
            $sampleStudent->fill(array_merge($studentData, ['nis' => 'siswa001']))->save();
        } else {
            $sampleStudent = Student::create(array_merge($studentData, ['nis' => 'siswa001']));
        }

        $studentUser->update([
            'username' => 'siswa001',
            'siswa_id' => $sampleStudent->id,
        ]);

        $sampleStudents = [
            ['nis' => '12301001', 'full_name' => 'Ahmad Fauzi', 'class_level' => 'X', 'rombel' => 'PPLG X-1', 'major' => 'PPLG', 'phone' => '081211110001'],
            ['nis' => '12301002', 'full_name' => 'Siti Aisyah', 'class_level' => 'XI', 'rombel' => 'TJKT XI-2', 'major' => 'TJKT', 'phone' => '081211110002'],
            ['nis' => '12301003', 'full_name' => 'Budi Santoso', 'class_level' => 'XII', 'rombel' => 'DKV XII-1', 'major' => 'DKV', 'phone' => '081211110003'],
        ];

        foreach ($sampleStudents as $student) {
            Student::updateOrCreate(['nis' => $student['nis']], array_merge($student, ['rayon_id' => $rayon->id]));
        }

        $sampleDuties = [
            [
                'rayon_id' => $rayon->id,
                'student_id' => $sampleStudent->id,
                'type' => 'rayon',
                'day' => 'Senin',
                'duty_date' => now()->startOfWeek(),
                'rombel' => 'PPLG XI-2',
                'members' => 'M. Iqbal Rafsandani, Siswa Contoh',
                'notes' => 'Bersih ruang rayon',
                'external_url' => 'https://forms.gle/piket-rayon-cisarua-5',
                'is_active' => true,
            ],
            [
                'rayon_id' => $rayon->id,
                'student_id' => $sampleStudent->id,
                'type' => 'toilet',
                'day' => 'Senin',
                'duty_date' => now()->startOfWeek(),
                'rombel' => 'Semua Rombel',
                'members' => 'Jadwal Piket Toilet Bulan Ini',
                'notes' => 'Jadwal Piket Toilet Bulan Ini',
                'external_url' => 'https://docs.google.com/spreadsheets/d/contoh-piket-toilet',
                'is_active' => true,
            ],
            [
                'rayon_id' => $rayon->id,
                'student_id' => Student::where('nis', '12301003')->value('id'),
                'type' => 'rayon',
                'day' => now()->locale('id')->dayName,
                'duty_date' => now()->toDateString(),
                'rombel' => 'DKV XII-1',
                'members' => 'Budi Santoso, Ahmad Fauzi',
                'notes' => 'Bersih ruang rayon',
                'external_url' => null,
                'is_active' => true,
            ],
        ];

        foreach ($sampleDuties as $duty) {
            DutySchedule::updateOrCreate(
                ['type' => $duty['type'], 'day' => $duty['day'], 'rombel' => $duty['rombel']],
                $duty,
            );
        }

        $this->call(RayonGroupSeeder::class);

        Event::updateOrCreate(
            ['title' => 'Kerja Bakti Rayon Cisarua 5'],
            [
                'location' => 'Halaman Rayon',
                'description' => 'Kegiatan kebersihan ruang rayon, penataan meja belajar, dan pengecekan inventaris bersama pembimbing rayon.',
                'starts_at' => now()->addDays(3)->setTime(8, 0),
                'ends_at' => now()->addDays(3)->setTime(11, 0),
                'rayon_id' => $rayon->id,
                'created_by' => $admin->id,
                'is_published' => true,
            ],
        );
    }
}
