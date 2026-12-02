<?php

namespace Database\Seeders;

use App\Models\StudentVerification;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::withTrashed()->updateOrCreate(
            ['email' => 'admin@usucomm.local'],
            [
                'name' => 'Super Admin',
                'nim' => 'ADMIN001',
                'faculty' => 'Administrator',
                'study_program' => 'System Management',
                'role' => 'super_admin',
                'permissions' => ['users', 'verification', 'moderation', 'bans', 'statistics', 'settings'],
                'account_status' => 'active',
                'verification_status' => 'approved',
                'email_verified_at' => now(),
                'verified_at' => now(),
                'is_online' => true,
                'last_seen_at' => now(),
                'password' => Hash::make('admin12345'),
            ]
        );

        if ($admin->trashed()) {
            $admin->restore();
        }

        $students = [
            [
                'name' => 'Nadia Putri Siregar',
                'email' => 'nadia.putri@students.usu.ac.id',
                'nim' => '231402001',
                'faculty' => 'Fasilkom-TI',
                'study_program' => 'Teknologi Informasi',
                'entry_year' => 2023,
                'bio' => 'Mahasiswa TI USU yang suka ngulik jaringan dan web app.',
                'verification_status' => 'approved',
                'is_online' => true,
                'student_note' => 'KTM aktif semester ganjil.',
            ],
            [
                'name' => 'Rizky Pratama Lubis',
                'email' => 'rizky.pratama@students.usu.ac.id',
                'nim' => '220401045',
                'faculty' => 'Teknik',
                'study_program' => 'Teknik Sipil',
                'entry_year' => 2022,
                'bio' => 'Cari teman diskusi lintas fakultas dan rekan ngopi di kampus.',
                'verification_status' => 'approved',
                'is_online' => true,
                'student_note' => 'Melampirkan foto KTM resmi USU.',
            ],
            [
                'name' => 'Siti Aisyah Nasution',
                'email' => 'siti.aisyah@students.usu.ac.id',
                'nim' => '240502018',
                'faculty' => 'Ekonomi dan Bisnis',
                'study_program' => 'Manajemen',
                'entry_year' => 2024,
                'bio' => 'Tertarik dengan komunitas bisnis kampus dan organisasi mahasiswa.',
                'verification_status' => 'approved',
                'is_online' => false,
                'student_note' => 'Verifikasi KTM angkatan 2024.',
            ],
            [
                'name' => 'Budi Santoso Ginting',
                'email' => 'budi.santoso@students.usu.ac.id',
                'nim' => '230100072',
                'faculty' => 'Kedokteran',
                'study_program' => 'Pendidikan Dokter',
                'entry_year' => 2023,
                'bio' => 'Mahasiswa FK USU, butuh teman ngobrol santai saat istirahat.',
                'verification_status' => 'pending',
                'is_online' => true,
                'student_note' => 'Mohon peninjauan verifikasi KTM saya.',
            ],
            [
                'name' => 'Kevin Tarigan',
                'email' => 'kevin.tarigan@students.usu.ac.id',
                'nim' => '250903011',
                'faculty' => 'FISIP',
                'study_program' => 'Ilmu Komunikasi',
                'entry_year' => 2025,
                'bio' => 'Mahasiswa baru FISIP USU, senang kenalan dengan teman baru.',
                'verification_status' => 'pending',
                'is_online' => false,
                'student_note' => 'Melampirkan bukti KTM sementara.',
            ],
        ];

        $studentPassword = Hash::make('password123');

        foreach ($students as $index => $item) {
            $isApproved = $item['verification_status'] === 'approved';
            $submittedAt = now()->subDays(5 - $index);

            $user = User::withTrashed()->updateOrCreate(
                ['email' => $item['email']],
                [
                    'name' => $item['name'],
                    'nim' => $item['nim'],
                    'faculty' => $item['faculty'],
                    'study_program' => $item['study_program'],
                    'entry_year' => $item['entry_year'],
                    'bio' => $item['bio'],
                    'role' => 'student',
                    'account_status' => 'active',
                    'verification_status' => $item['verification_status'],
                    'email_verified_at' => $isApproved ? $submittedAt : null,
                    'verified_at' => $isApproved ? $submittedAt->copy()->addHours(4) : null,
                    'is_online' => $item['is_online'],
                    'last_seen_at' => $item['is_online'] ? now() : now()->subHours($index + 1),
                    'password' => $studentPassword,
                ]
            );

            if ($user->trashed()) {
                $user->restore();
            }

            StudentVerification::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'document_type' => 'ktm',
                    'ktm_path' => 'verifications/ktm-' . $item['nim'] . '.jpg',
                    'selfie_ktm_path' => null,
                    'student_note' => $item['student_note'],
                    'reviewed_by' => $isApproved ? $admin->id : null,
                    'status' => $item['verification_status'],
                    'revision_note' => null,
                    'submitted_at' => $submittedAt,
                    'reviewed_at' => $isApproved ? $submittedAt->copy()->addHours(4) : null,
                ]
            );
        }
    }
}
