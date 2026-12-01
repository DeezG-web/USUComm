<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // 1. Presence / status online user (untuk fitur Friends, Matching, dan Chat)
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_online')->default(false)->after('verified_at');
            $table->timestamp('last_seen_at')->nullable()->after('is_online');
        });

        // 2. Bukti dokumen verifikasi mahasiswa (KTM / KRS / surat aktif) & catatan mahasiswa
        Schema::table('student_verifications', function (Blueprint $table) {
            $table->string('document_type', 30)->default('ktm')->after('user_id');
            $table->string('ktm_path')->nullable()->after('document_type');
            $table->string('selfie_ktm_path')->nullable()->after('ktm_path');
            $table->text('student_note')->nullable()->after('selfie_ktm_path');
        });

        // 3. Antrean pencarian Random Match real-time
        Schema::create('match_queues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('mode', 20)->default('chat'); // chat | voice | video
            $table->string('preferred_faculty', 120)->nullable();
            $table->string('status', 20)->default('waiting'); // waiting | matched | cancelled
            $table->timestamp('joined_at');
            $table->timestamp('matched_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'mode', 'joined_at']);
        });

        // 4. Lengkapi tabel matches dengan room, mode, status sesi, dan waktu mulai/selesai
        Schema::table('matches', function (Blueprint $table) {
            $table->string('room_code', 64)->unique()->nullable()->after('matched_user_id');
            $table->string('mode', 20)->default('chat')->after('room_code'); // chat | voice | video
            $table->string('status', 20)->default('active')->after('mode'); // active | ended | skipped | reported
            $table->timestamp('started_at')->nullable()->after('status');
            $table->timestamp('ended_at')->nullable()->after('started_at');
            $table->foreignId('ended_by')->nullable()->after('ended_at')->constrained('users')->nullOnDelete();

            $table->index(['status', 'created_at']);
        });

        // 5. Sistem pertemanan & permintaan teman (Friends & Friend Requests)
        Schema::create('friendships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requester_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('addressee_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20)->default('pending'); // pending | accepted | declined | blocked
            $table->foreignId('matched_via_id')->nullable()->constrained('matches')->nullOnDelete();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();

            $table->unique(['requester_id', 'addressee_id']);
            $table->index(['addressee_id', 'status']);
        });

        // 6. Lengkapi tabel messages untuk chat 1-on-1, chat match, lampiran, dan read receipt
        Schema::table('messages', function (Blueprint $table) {
            $table->foreignId('match_id')->nullable()->after('receiver_id')->constrained('matches')->nullOnDelete();
            $table->string('type', 20)->default('text')->after('match_id'); // text | image | file | system | call_log
            $table->string('attachment_path')->nullable()->after('body');
            $table->timestamp('read_at')->nullable()->after('attachment_path');
            $table->softDeletes();

            $table->index(['sender_id', 'receiver_id', 'created_at']);
            $table->index(['receiver_id', 'read_at']);
        });

        // 7. Sesi panggilan suara/video P2P (WebRTC)
        Schema::create('call_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('room_code', 64)->unique();
            $table->foreignId('match_id')->nullable()->constrained('matches')->nullOnDelete();
            $table->foreignId('caller_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('callee_id')->constrained('users')->cascadeOnDelete();
            $table->string('call_type', 15)->default('voice'); // voice | video
            $table->string('status', 20)->default('ringing'); // ringing | accepted | rejected | missed | ended | failed
            $table->timestamp('started_at')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->timestamps();

            $table->index(['callee_id', 'status']);
        });

        // 8. Signaling WebRTC (pertukaran SDP offer/answer & ICE candidates)
        Schema::create('webrtc_signals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('call_session_id')->constrained('call_sessions')->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('receiver_id')->constrained('users')->cascadeOnDelete();
            $table->string('signal_type', 20); // offer | answer | ice-candidate | hangup
            $table->longText('payload');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();

            $table->index(['receiver_id', 'consumed_at']);
        });

        // 9. Konteks pelaporan (match/pesan), metadata lampiran bukti, dan bukti banding
        Schema::table('reports', function (Blueprint $table) {
            $table->foreignId('match_id')->nullable()->after('reported_user_id')->constrained('matches')->nullOnDelete();
            $table->foreignId('message_id')->nullable()->after('match_id')->constrained('messages')->nullOnDelete();
        });

        Schema::table('report_evidences', function (Blueprint $table) {
            $table->string('mime_type', 100)->nullable()->after('file_name');
            $table->unsignedInteger('file_size')->nullable()->after('mime_type');
        });

        Schema::table('ban_appeals', function (Blueprint $table) {
            $table->string('evidence_path')->nullable()->after('message');
        });

        // 10. Tabel notifikasi standar Laravel (pesan baru, permintaan teman, status verifikasi, admin)
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');

        Schema::table('ban_appeals', function (Blueprint $table) {
            $table->dropColumn('evidence_path');
        });

        Schema::table('report_evidences', function (Blueprint $table) {
            $table->dropColumn(['mime_type', 'file_size']);
        });

        Schema::table('reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('message_id');
            $table->dropConstrainedForeignId('match_id');
        });

        Schema::dropIfExists('webrtc_signals');
        Schema::dropIfExists('call_sessions');

        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex(['sender_id', 'receiver_id', 'created_at']);
            $table->dropIndex(['receiver_id', 'read_at']);
            $table->dropConstrainedForeignId('match_id');
            $table->dropSoftDeletes();
            $table->dropColumn(['type', 'attachment_path', 'read_at']);
        });

        Schema::dropIfExists('friendships');

        Schema::table('matches', function (Blueprint $table) {
            $table->dropIndex(['status', 'created_at']);
            $table->dropConstrainedForeignId('ended_by');
            $table->dropColumn(['room_code', 'mode', 'status', 'started_at', 'ended_at']);
        });

        Schema::dropIfExists('match_queues');

        Schema::table('student_verifications', function (Blueprint $table) {
            $table->dropColumn(['document_type', 'ktm_path', 'selfie_ktm_path', 'student_note']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['is_online', 'last_seen_at']);
        });
    }
};
