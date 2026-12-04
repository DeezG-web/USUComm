# USUComm — Rencana Migrasi Arsitektur (Laravel + Vanilla JS → React + Express + Socket.io)

Dokumen ini berisi hasil analisis menyeluruh terhadap basis kode **USUComm** saat ini (Laravel 12 + Blade + Vanilla JS + PeerJS) serta cetak biru arsitektur dan langkah inisialisasi untuk migrasi ke stack modern:

- **Frontend:** React (Vite) + Tailwind CSS + PeerJS + Socket.io Client
- **Backend:** Node.js (Express.js) + Socket.io + Prisma ORM (MySQL) + *(Opsional)* Self-hosted PeerServer

> **Catatan Ruang Lingkup:** Analisis ini dilakukan secara *read-only* tanpa mengubah atau menghapus satu pun file Laravel yang ada.

---

## Ringkasan Eksekutif: Mengapa Stack Laravel + Vanilla JS Kurang Cocok untuk P2P Real-Time?

Berdasarkan audit kode pada `PeerController.php`, `p2p-core.js` (2.146 baris), `p2p-messages.js` (1.101 baris), dan `p2p-friends.js` (516 baris), ditemukan 5 bottleneck arsitektural utama yang langsung terselesaikan dengan migrasi ke **React SPA + Express + Socket.io**:

1. **HTTP Polling Berlebihan untuk Presence & Direktori:** Setiap klien menembak `POST /p2p/heartbeat` setiap 20 detik, `GET /p2p/peers` setiap 10 detik, dan `GET /p2p/friends` setiap 10–15 detik ke MySQL melalui PHP-FPM. Dengan Socket.io, status online/offline dideteksi secara instan via event `connect`/`disconnect` tanpa *polling* ke database.
2. **Race Condition & Glare pada Random Match:** `GET /p2p/random-match` melakukan query `inRandomOrder()->first()` setiap 3 detik tanpa penguncian atomik (*atomic lock*). Dua pengguna dapat menarik kandidat yang sama bersamaan, menyebabkan tabrakan koneksi (*glare*), penolakan `{ type: 'busy' }`, atau *ghost peer* hingga 6 detik. Dengan antrean *in-memory* di Socket.io, pemasangan pasangan (*pairing*) bersifat atomik dan deterministik (`isInitiator: true/false`).
3. **Hilangnya Sesi PeerJS Saat Pindah Halaman (MPA vs SPA):** Karena Laravel bersifat *Multi-Page Application*, berpindah dari `/matching` ke `/messages` menghancurkan `new Peer(nim)` dan menginisialisasi ulang dengan NIM yang sama. Inilah alasan kedua skrip Vanilla JS terpaksa memakai *hack* retry 1 detik untuk error `unavailable-id` serta *workaround* mendaftarkan status `busy` di `/messages` agar tidak ditarik Random Match. Di React SPA, satu `PeerProvider` & `SocketProvider` global hidup persisten lintas halaman.
4. **Ketergantungan pada `beforeunload` & `sendBeacon`:** Pembersihan tabel `active_peers` bergantung pada `navigator.sendBeacon('/p2p/remove')` yang sering gagal saat tab *crash* atau koneksi terputus mendadak, sehingga pengguna terlihat online hingga 60 detik (*cutoff* `now()->subMinute()`).
5. **Pengelolaan State DOM Imperatif yang Rentan:** `p2p-core.js` mengelola >30 variabel state global, >50 referensi elemen DOM manual, serta 7 timer berbeda secara imperatif. Migrasi ke React Hooks & Context memisahkan *signaling*, *media stream*, *WebRTC DataChannel*, dan rendering UI secara deklaratif.

---

## 1. Analisis Struktur Database (Migration & Model)

### 1.1 Inventaris Tabel Laravel Saat Ini

Hasil pembacaan terhadap seluruh **7 file migrasi** di `database/migrations/` dan **17 model** di `app/Models/` menunjukkan adanya evolusi desain (termasuk tabel yang ditimpa ulang dan tabel *legacy* yang tidak dipakai lagi oleh implementasi P2P aktif).

#### A. Tabel Inti P2P & Identitas (Wajib Migrasi — Fase 1)

| Tabel | Sumber Migrasi | Model | Peran & Catatan Penting |
| :--- | :--- | :--- | :--- |
| **`users`** | `0001_01_01_000000`, `2026_11_27_000000`, `2026_12_01_000000` | `User.php` | Data identitas mahasiswa USU, kredensial auth, `nim` (digunakan sebagai PeerJS ID!), role/permissions, status akun & verifikasi, presence (`is_online`, `last_seen_at`), dan `deleted_at` (soft delete). |
| **`user_preferences`** | `2026_11_27_000001` | *(Query Builder di `SettingsController` & `PageController`)* | Relasi 1-to-1 ke `users`. Menyimpan privasi Random Match (`show_name_in_match`, `show_nim_in_match`, `allow_friend_requests`, `message_notifications`). |
| **`active_peers`** | `2026_12_02_000001`, `2026_12_03_000002` | `ActivePeer.php` | Relasi 1-to-1 ke `users` (`user_id` UNIQUE) dan `peer_id` VARCHAR(128) UNIQUE. **Perhatian:** Migrasi `2026_12_03_000002` mengubah kolom `status` dari `ENUM('available','busy')` menjadi `VARCHAR(20)` default `'available'`. *Online cutoff* ditentukan dari `updated_at >= NOW() - 1 menit`. |
| **`friendships`** | `2026_12_01_000000` *(ditimpa)* → **`2026_12_03_000001`** *(final)* | `Friendship.php` | **Perhatian:** Migrasi `2026_12_03_000001` men-`DROP` skema lama (`requester_id`/`addressee_id`) dan membuat ulang dengan `sender_id`, `receiver_id`, dan `status ENUM('pending', 'accepted', 'rejected')`. Unik pada pasangan `(sender_id, receiver_id)`. |

#### B. Tabel Pendukung Moderasi, Verifikasi & Admin (Migrasi Opsional — Fase 2)

| Tabel | Model | Peran |
| :--- | :--- | :--- |
| `student_verifications` | `StudentVerification.php` | Pengajuan verifikasi KTM/KRS/surat aktif (`ktm_path`, `selfie_ktm_path`, `status`, `reviewed_by`). |
| `reports` & `report_evidences` | `Report.php`, `ReportEvidence.php` | Pelaporan pengguna beserta lampiran bukti (maks 3 file). |
| `user_restrictions` & `ban_appeals` | `UserRestriction.php`, `BanAppeal.php` | Sanksi *temporary/permanent ban* (otomatis di-lift via `syncExpiredRestrictions()`) dan pengajuan banding. |
| `activity_logs` & `audit_logs` | `ActivityLog.php`, `AuditLog.php` | Pencatatan aktivitas user dan jejak audit admin. |
| `system_settings` | `SystemSetting.php` | Konfigurasi dinamis key-value (`password_min_length`, `manual_verification`, `moderation_categories`). |
| `notifications` | *(Laravel built-in)* | Tabel notifikasi polymorphic Laravel. |

#### C. Tabel Legacy / Tidak Terpakai di Alur P2P Saat Ini (Disarankan Tidak Dimigrasi)

| Tabel | Model | Alasan Deprecated |
| :--- | :--- | :--- |
| **`saved_peers`** | `SavedPeer.php` | Dibuat di `2026_12_02_000001`, tetapi **sudah digantikan sepenuhnya oleh `friendships` (`status = 'accepted'`)** pada `PeerController.php`. Meski key JSON `/p2p/peers` masih bernama `saved_peers`, datanya ditarik dari tabel `friendships`. |
| **`match_queues`** | `MatchQueue.php` | Rancangan lama antrean match berbasis DB; tidak digunakan oleh `PeerController`. Akan digantikan oleh antrean *in-memory* (atau Redis) di Socket.io. |
| **`matches`** | `MatchRecord.php` | Riwayat sesi match; tidak ditulis oleh alur PeerJS saat ini (bisa dipertahankan hanya jika ingin statistik match untuk admin panel). |
| **`messages`** | `Message.php` | Arsitektur P2P saat ini menegaskan *zero server storage* untuk chat teks & file (semua lewat WebRTC DataChannel). |
| **`call_sessions` & `webrtc_signals`** | `CallSession.php`, `WebrtcSignal.php` | Rancangan lama signaling WebRTC via MySQL; telah digantikan oleh PeerJS & Socket.io. |

---

### 1.2 Pemetaan Detail Kolom, Tipe Data & Relasi Inti

```mermaid
erDiagram
    USERS ||--o| USER_PREFERENCES : "hasOne (user_id UNIQUE)"
    USERS ||--o| ACTIVE_PEERS : "hasOne (user_id UNIQUE)"
    USERS ||--o{ FRIENDSHIPS : "sender_id (sentFriendRequests)"
    USERS ||--o{ FRIENDSHIPS : "receiver_id (receivedFriendRequests)"
    USERS ||--o{ STUDENT_VERIFICATIONS : "hasMany (user_id)"
    USERS ||--o{ USER_RESTRICTIONS : "hasMany (user_id)"
    USER_RESTRICTIONS ||--o{ BAN_APPEALS : "hasMany (restriction_id)"
    USERS ||--o{ REPORTS : "reporter_id / reported_user_id"
    REPORTS ||--o{ REPORT_EVIDENCES : "hasMany (report_id)"

    USERS {
        bigint id PK
        varchar name
        varchar email UK
        varchar nim UK "VARCHAR(30) — juga dipakai sebagai PeerJS ID"
        varchar role "student|moderator|admin|super_admin"
        json permissions "nullable"
        varchar account_status "active|suspended|banned"
        varchar verification_status "pending|approved|need_revision|rejected"
        varchar faculty "nullable"
        varchar study_program "nullable"
        smallint entry_year "unsigned nullable"
        varchar avatar "nullable"
        varchar bio "VARCHAR(500) nullable"
        varchar password "bcrypt hash"
        boolean is_online "default false"
        timestamp last_seen_at "nullable"
        timestamp verified_at "nullable"
        timestamp deleted_at "soft delete"
    }

    USER_PREFERENCES {
        bigint id PK
        bigint user_id FK "UNIQUE CASCADE"
        boolean show_name_in_match "default true"
        boolean show_nim_in_match "default false"
        boolean allow_friend_requests "default true"
        boolean message_notifications "default true"
    }

    ACTIVE_PEERS {
        bigint id PK
        bigint user_id FK "UNIQUE CASCADE"
        varchar peer_id UK "VARCHAR(128)"
        varchar status "VARCHAR(20) available|busy"
        timestamp updated_at "INDEX(status, updated_at)"
    }

    FRIENDSHIPS {
        bigint id PK
        bigint sender_id FK "CASCADE"
        bigint receiver_id FK "CASCADE"
        enum status "pending|accepted|rejected"
        timestamp created_at
        timestamp updated_at
    }
```

#### Catatan Relasi & Constraint Penting pada `friendships`:
- **Composite Unique Index:** `UNIQUE(sender_id, receiver_id)` mencegah duplikasi arah yang sama, tetapi secara skema DB masih mengizinkan `(A, B)` dan `(B, A)` bila tidak dijaga di level aplikasi.
- **Penanganan di `PeerController::friendRequest()`:**
  - Mengecek dua arah `(sender=me, receiver=target)` OR `(sender=target, receiver=me)`.
  - Jika sudah `accepted` → kembalikan status `accepted`.
  - Jika `pending` dan `sender_id === target` → **otomatis diterima (`accepted`)** (mutual request).
  - Jika sebelumnya `rejected` → record lama di-`DELETE` lalu dibuat baris baru dengan `sender_id` terbaru berstatus `pending`.
- **Composite Indexes:** `(receiver_id, status)` untuk query *incoming requests* cepat, dan `(sender_id, status)` untuk *sent requests*.

---

### 1.3 Pilihan ORM & Rancangan Skema Baru (Prisma ORM + MySQL)

**Rekomendasi ORM:** **Prisma ORM (`prisma@^6` + `@prisma/client@^6`)**

**Alasan Pemilihan dibanding Sequelize:**
1. Skema deklaratif terpusat di satu file (`prisma/schema.prisma`) yang sekaligus menjadi dokumentasi sumber kebenaran (*single source of truth*).
2. *Auto-generated query client* dengan *autocomplete* relasi, enum, dan validasi tipe yang kuat.
3. Dukungan penuh `@map` / `@@map` sehingga skema baru dapat **langsung terhubung ke database MySQL `usucomm` yang sudah ada** tanpa merusak konvensi `snake_case` atau kehilangan data mahasiswa yang sudah terdaftar.
4. Migrasi skema otomatis dan deterministik (`prisma migrate dev`).

> **Catatan Arsitektur untuk `active_peers`:** Di Express + Socket.io, daftar peer aktif dan antrean *Random Match* sebaiknya disimpan di **In-Memory Store (`Map` di Node.js, atau Redis jika multi-instance)** untuk latensi <1ms dan *cleanup* instan saat socket putus. Model `ActivePeer` tetap disertakan di skema Prisma di bawah sebagai opsional sinkronisasi/fallback (atau kompatibilitas jika masih ingin memantau peer aktif via database).

#### Rancangan `server/prisma/schema.prisma`

```prisma
generator client {
  provider = "prisma-client-js"
}

datasource db {
  provider = "mysql"
  url      = env("DATABASE_URL")
}

enum FriendshipStatus {
  pending
  accepted
  rejected
}

enum UserRole {
  student
  moderator
  admin
  super_admin
}

enum AccountStatus {
  active
  suspended
  banned
}

enum VerificationStatus {
  pending
  approved
  need_revision
  rejected
}

model User {
  id                 BigInt             @id @default(autoincrement()) @db.UnsignedBigInt
  name               String             @db.VarChar(255)
  email              String             @unique @db.VarChar(255)
  nim                String             @unique @db.VarChar(30)
  role               String             @default("student") @db.VarChar(20)
  permissions        Json?
  accountStatus      String             @default("active") @map("account_status") @db.VarChar(20)
  verificationStatus String             @default("pending") @map("verification_status") @db.VarChar(20)
  faculty            String?            @db.VarChar(255)
  studyProgram       String?            @map("study_program") @db.VarChar(255)
  entryYear          Int?               @map("entry_year") @db.UnsignedSmallInt
  avatar             String?            @db.VarChar(255)
  bio                String?            @db.VarChar(500)
  password           String             @db.VarChar(255)
  emailVerifiedAt    DateTime?          @map("email_verified_at")
  verifiedAt         DateTime?          @map("verified_at")
  isOnline           Boolean            @default(false) @map("is_online")
  lastSeenAt         DateTime?          @map("last_seen_at")
  rememberToken      String?            @map("remember_token") @db.VarChar(100)
  createdAt          DateTime           @default(now()) @map("created_at")
  updatedAt          DateTime           @updatedAt @map("updated_at")
  deletedAt          DateTime?          @map("deleted_at")

  // Relasi Inti P2P & Profil
  preference             UserPreference?
  activePeer             ActivePeer?
  sentFriendRequests     Friendship[]          @relation("FriendshipSender")
  receivedFriendRequests Friendship[]          @relation("FriendshipReceiver")

  // Relasi Moderasi & Verifikasi (Fase 2)
  verifications          StudentVerification[] @relation("VerificationUser")
  reviewedVerifications  StudentVerification[] @relation("VerificationReviewer")
  restrictions           UserRestriction[]     @relation("RestrictionUser")
  reportsSent            Report[]              @relation("ReportSender")
  reportsReceived        Report[]              @relation("ReportTarget")

  @@index([accountStatus])
  @@index([isOnline, lastSeenAt])
  @@map("users")
}

model UserPreference {
  id                   BigInt   @id @default(autoincrement()) @db.UnsignedBigInt
  userId               BigInt   @unique @map("user_id") @db.UnsignedBigInt
  showNameInMatch      Boolean  @default(true) @map("show_name_in_match")
  showNimInMatch       Boolean  @default(false) @map("show_nim_in_match")
  allowFriendRequests  Boolean  @default(true) @map("allow_friend_requests")
  messageNotifications Boolean  @default(true) @map("message_notifications")
  createdAt            DateTime @default(now()) @map("created_at")
  updatedAt            DateTime @updatedAt @map("updated_at")

  user User @relation(fields: [userId], references: [id], onDelete: Cascade)

  @@map("user_preferences")
}

// Opsional: Pada arsitektur Socket.io, presence utama dikelola in-memory / Redis.
// Tabel ini dipertahankan jika ingin kompatibilitas DB lama atau audit peer aktif.
model ActivePeer {
  id        BigInt   @id @default(autoincrement()) @db.UnsignedBigInt
  userId    BigInt   @unique @map("user_id") @db.UnsignedBigInt
  peerId    String   @unique @map("peer_id") @db.VarChar(128)
  status    String   @default("available") @db.VarChar(20) // available | searching | busy
  createdAt DateTime @default(now()) @map("created_at")
  updatedAt DateTime @updatedAt @map("updated_at")

  user User @relation(fields: [userId], references: [id], onDelete: Cascade)

  @@index([status, updatedAt])
  @@map("active_peers")
}

model Friendship {
  id         BigInt           @id @default(autoincrement()) @db.UnsignedBigInt
  senderId   BigInt           @map("sender_id") @db.UnsignedBigInt
  receiverId BigInt           @map("receiver_id") @db.UnsignedBigInt
  status     FriendshipStatus @default(pending)
  createdAt  DateTime         @default(now()) @map("created_at")
  updatedAt  DateTime         @updatedAt @map("updated_at")

  sender   User @relation("FriendshipSender", fields: [senderId], references: [id], onDelete: Cascade)
  receiver User @relation("FriendshipReceiver", fields: [receiverId], references: [id], onDelete: Cascade)

  @@unique([senderId, receiverId])
  @@index([receiverId, status])
  @@index([senderId, status])
  @@map("friendships")
}

// --- Model Pendukung Fase 2 (Verifikasi, Moderasi & Pengaturan Sistem) ---

model StudentVerification {
  id            BigInt    @id @default(autoincrement()) @db.UnsignedBigInt
  userId        BigInt    @map("user_id") @db.UnsignedBigInt
  documentType  String    @default("ktm") @map("document_type") @db.VarChar(30)
  ktmPath       String?   @map("ktm_path") @db.VarChar(255)
  selfieKtmPath String?   @map("selfie_ktm_path") @db.VarChar(255)
  studentNote   String?   @map("student_note") @db.Text
  reviewedBy    BigInt?   @map("reviewed_by") @db.UnsignedBigInt
  status        String    @default("pending") @db.VarChar(20)
  revisionNote  String?   @map("revision_note") @db.Text
  submittedAt   DateTime? @map("submitted_at")
  reviewedAt    DateTime? @map("reviewed_at")
  createdAt     DateTime  @default(now()) @map("created_at")
  updatedAt     DateTime  @updatedAt @map("updated_at")

  user     User  @relation("VerificationUser", fields: [userId], references: [id], onDelete: Cascade)
  reviewer User? @relation("VerificationReviewer", fields: [reviewedBy], references: [id], onDelete: SetNull)

  @@map("student_verifications")
}

model UserRestriction {
  id        BigInt    @id @default(autoincrement()) @db.UnsignedBigInt
  userId    BigInt    @map("user_id") @db.UnsignedBigInt
  adminId   BigInt    @map("admin_id") @db.UnsignedBigInt
  type      String    @db.VarChar(20) // warning | temporary_ban | permanent_ban
  reason    String    @db.VarChar(255)
  startsAt  DateTime  @map("starts_at")
  expiresAt DateTime? @map("expires_at")
  liftedAt  DateTime? @map("lifted_at")
  liftedBy  BigInt?   @map("lifted_by") @db.UnsignedBigInt
  createdAt DateTime  @default(now()) @map("created_at")
  updatedAt DateTime  @updatedAt @map("updated_at")

  user User @relation("RestrictionUser", fields: [userId], references: [id], onDelete: Cascade)

  @@map("user_restrictions")
}

model Report {
  id             BigInt    @id @default(autoincrement()) @db.UnsignedBigInt
  reporterId     BigInt    @map("reporter_id") @db.UnsignedBigInt
  reportedUserId BigInt    @map("reported_user_id") @db.UnsignedBigInt
  category       String    @db.VarChar(40)
  description    String    @db.Text
  priority       String    @default("medium") @db.VarChar(20)
  status         String    @default("open") @db.VarChar(20)
  moderatorId    BigInt?   @map("moderator_id") @db.UnsignedBigInt
  moderatorNote  String?   @map("moderator_note") @db.Text
  resolvedAt     DateTime? @map("resolved_at")
  createdAt      DateTime  @default(now()) @map("created_at")
  updatedAt      DateTime  @updatedAt @map("updated_at")

  reporter     User @relation("ReportSender", fields: [reporterId], references: [id], onDelete: Cascade)
  reportedUser User @relation("ReportTarget", fields: [reportedUserId], references: [id], onDelete: Cascade)

  @@map("reports")
}

model SystemSetting {
  id        BigInt   @id @default(autoincrement()) @db.UnsignedBigInt
  key       String   @unique @db.VarChar(255)
  value     String?  @db.Text
  createdAt DateTime @default(now()) @map("created_at")
  updatedAt DateTime @updatedAt @map("updated_at")

  @@map("system_settings")
}
```

> **Tip Integrasi Express + Prisma `BigInt`:** Karena kolom `id` MySQL Laravel memakai `BIGINT UNSIGNED`, Prisma mengembalikannya sebagai JavaScript `BigInt`. Tambahkan helper serialisasi (atau konversi `Number(id)` / `id.toString()`) di DTO response Express agar `res.json()` tidak melempar `TypeError: Do not know how to serialize a BigInt`. Jika membangun database baru dari awal (bukan reuse tabel Laravel), tipe `Int @id @default(autoincrement())` lebih ergonomis di Node.js.

---

## 2. Analisis Workflow API & Signaling (Routes & Controllers)

### 2.1 Audit Endpoint Laravel Saat Ini (`routes/web.php`)

Saat ini **tidak ada file `routes/api.php`**. Seluruh endpoint JSON P2P berada di dalam `routes/web.php` di bawah prefix `/p2p` dan dilindungi middleware `['auth', 'active.account']` berbasis session cookie + CSRF token.

#### A. Endpoint Autentikasi, Profil & Pengaturan
| Method & Path | Controller | Fungsi Saat Ini |
| :--- | :--- | :--- |
| `POST /login` | `AuthController@login` | Validasi email/password, cek `syncExpiredRestrictions()`, blokir akun `suspended`/`banned`, set `is_online = true`, redirect `/admin` atau `/dashboard`. Rate limit `10/min`. |
| `POST /register` | `AuthController@register` | Validasi `name`, `email` (unique), `nim` (unique, max 30), `faculty`, `study_program`, `entry_year`, `password` (min dari `system_settings`, default 8). Buat `User` + draft `StudentVerification`. |
| `POST /logout` | `AuthController@logout` | Set `is_online = false`, invalidate session. |
| `PATCH /profile` | `ProfileController@update` | Edit nama, NIM (unique), fakultas, prodi, tahun masuk, bio, upload `avatar` (max 2MB). |
| `POST /profile/verification` | `VerificationSubmissionController@store` | Upload dokumen `ktm_file` & opsional `selfie_ktm_file` (max 4MB). |
| `POST /settings` | `SettingsController@update` | Upsert `user_preferences` (`show_name_in_match`, `show_nim_in_match`, `allow_friend_requests`, `message_notifications`). |
| `GET/POST /reports`, `/appeals` | `ReportController`, `BanAppealController` | Pelaporan pengguna & pengajuan banding ban/suspend. |
| `/admin/*` (17 routes) | `Admin/*Controller` | Panel moderasi, verifikasi KTM, manajemen user, ban/appeal, statistik, system settings. |

#### B. Endpoint P2P & Pertemanan (`PeerController.php` — Prefix `/p2p`)
| Method & Path | Controller Method | Parameter / Payload | Cara Kerja Saat Ini & Masalahnya |
| :--- | :--- | :--- | :--- |
| `POST /p2p/register` | `register()` | `{ peer_id?, status?: 'available'\|'busy' }` | Upsert `active_peers` (default `peer_id = user.nim`). Jika `peer_id` dipakai user lain tapi `updated_at < 1 menit lalu`, hapus record basi lalu ambil alih. |
| `POST /p2p/heartbeat` | `heartbeat()` | `{ peer_id?, status?: 'available'\|'busy' }` | Dipanggil setiap **20 detik** untuk memperbarui `updated_at` agar tetap dianggap online. |
| `POST /p2p/remove` | `remove()` | `{ peer_id? }` | Dipanggil lewat `navigator.sendBeacon()` pada event `beforeunload` untuk menghapus baris dari `active_peers`. |
| `GET /p2p/peers` | `peers()` | — | Dipanggil setiap **10 detik** di Lobby. Mengembalikan `peers` (semua peer online dalam 1 menit terakhir beserta `relationship_status`) dan `saved_peers` (daftar teman `accepted` dengan status online/offline). |
| `GET /p2p/random-match` | `randomMatch()` | `?exclude_peer_id=...` | Dipanggil setiap **3 detik** selama `#searching-state` (timeout 15 detik). Memilih 1 baris `active_peers` acak (`status = available`, `updated_at >= 1 menit`). **Tanpa locking** sehingga rentan *race condition* & *glare*. |
| `GET /p2p/users/search` | `searchUsers()` | `?q=...` | Cari mahasiswa aktif berdasarkan `LOWER(nim)` atau `LOWER(name)` (limit 25, exact NIM diurutkan pertama), lengkap dengan `is_online`, `peer_id`, `relationship_status`. |
| `POST /p2p/friend-request` *(alias: `POST /p2p/add-peer`)* | `friendRequest()` | `{ user_id?, nim?, peer_id?, identifier? }` | Kirim permintaan pertemanan. Mendukung *auto-accept* jika pihak lawan sudah mengirim request duluan, dan *reset* jika status lama `rejected`. |
| `GET /p2p/friends` | `friends()` | — | Dipanggil setiap **10–15 detik** di `/messages` & `/friends`. Mengembalikan `incoming_requests`, `sent_requests`, `friends` (diurutkan online dulu lalu nama), serta `counts`. |
| `POST /p2p/friend-respond` | `friendRespond()` | `{ friendship_id?\|sender_id?\|nim?, status: 'accepted'\|'rejected' }` | Memverifikasi atau menolak permintaan pertemanan masuk berstatus `pending`. |

---

### 2.2 Klasifikasi Migrasi: REST API vs. WebSocket (Socket.io)

Pemisahan tanggung jawab di backend Express.js mengikuti prinsip: **operasi CRUD persisten & autentikasi tetap di REST API**, sedangkan **status kehadiran (*presence*), antrean *matchmaking*, dan notifikasi real-time dipindah ke Socket.io**.

#### A. Tetap Menjadi REST API (Express.js `/api/*`)

| Endpoint Express Baru | Pengganti Laravel | Autentikasi | Keterangan |
| :--- | :--- | :--- | :--- |
| `POST /api/auth/register` | `POST /register` | Public (rate-limited) | Hash password dengan `bcryptjs` (kompatibel dengan hash `$2y$`/`$2b$` Laravel jika reuse DB). |
| `POST /api/auth/login` | `POST /login` | Public (rate-limited) | Cek `account_status` & expired ban; terbitkan **JWT** (Access Token + HttpOnly Refresh Cookie atau Bearer Token). |
| `POST /api/auth/logout` | `POST /logout` | JWT Auth | Clear cookie / blacklist refresh token, update `is_online = false`. |
| `GET /api/auth/me` | `window.AUTH_USER` | JWT Auth | Mengembalikan profil user aktif + `user_preferences` + konfigurasi `iceServers` (STUN/TURN). |
| `PATCH /api/profile` | `PATCH /profile` | JWT Auth | Update profil & upload avatar via `multer`. |
| `PUT /api/settings` | `POST /settings` | JWT Auth | Update `user_preferences` (privasi nama/NIM saat match, izin friend request, notifikasi). |
| `GET /api/users/search?q=` | `GET /p2p/users/search` | JWT Auth | Pencarian mahasiswa berdasarkan NIM/nama + pengayaan status `is_online` secara langsung dari Socket.io Presence Store! |
| `GET /api/friends` | `GET /p2p/friends` | JWT Auth | Ambil daftar `friends`, `incoming_requests`, `sent_requests`, dan `counts` (status `is_online` diambil real-time dari Presence Store, bukan `updated_at` 1 menit). |
| `POST /api/friends/request` | `POST /p2p/friend-request` & `/add-peer` | JWT Auth | Simpan ke MySQL + **trigger `io.to(targetRoom).emit('friend:request_received')`** jika target sedang online. |
| `POST /api/friends/respond` | `POST /p2p/friend-respond` | JWT Auth | Update `accepted`/`rejected` + **trigger `io.to(senderRoom).emit('friend:request_responded')`**. |
| `GET /api/webrtc/config` | `config/webrtc.php` | JWT Auth | Mengembalikan daftar `iceServers` (STUN/TURN) dan konfigurasi PeerServer. |
| *(Fase 2)* `/api/verification`, `/api/reports`, `/api/appeals`, `/api/admin/*` | Controller terkait | JWT Auth (+ Role Guard) | Dimigrasi setelah fitur inti P2P stabil. |

#### B. Dipindah Menjadi Event Socket.io (Real-Time Signaling & Presence)

Autentikasi Socket.io dilakukan pada tahap **handshake middleware (`io.use`)** dengan memverifikasi JWT, lalu menyematkan `socket.user = { id, nim, name, faculty }` dan bergabung ke personal room `user:{userId}` serta `nim:{nim}`.

| Arah | Nama Event Socket.io | Menggantikan Endpoint / Mekanisme Lama | Payload & Perilaku |
| :--- | :--- | :--- | :--- |
| **Client → Server** | *(Handshake +)* `presence:register` | `POST /p2p/register`, `POST /p2p/heartbeat`, `POST /p2p/remove` | Mendaftarkan `{ peerId: nim, status: 'idle' \| 'searching' \| 'busy' }` ke *In-Memory Presence Map*. Jika NIM sudah aktif di socket lain, server mengirim event `presence:duplicate_session` (menggantikan error `unavailable-id` yang membingungkan). Saat TCP/WS putus (`disconnect`), server langsung menghapus peer tanpa perlu heartbeat 20 detik atau `sendBeacon`. |
| **Client → Server** | `presence:update_status` | `POST /p2p/heartbeat` (ubah status) | Mengubah status peer secara eksplisit (`idle` / `available` / `busy`) saat berpindah antara Lobby, Messages, atau sedang dalam panggilan. |
| **Server → Client** | `presence:peers_update` | `GET /p2p/peers` (polling 10 detik) | Push otomatis daftar peer online yang tersedia dan status online/offline teman ke klien yang berada di Lobby atau halaman Teman/Pesan. |
| **Server → Client** | `presence:friend_status` | `GET /p2p/friends` (polling 10–15 detik) | Broadcast ringan `{ userId, nim, isOnline, status }` hanya kepada teman `accepted` yang sedang online ketika seorang user login/logout/berubah status. |
| **Client → Server** | `match:join` | `GET /p2p/random-match` (polling 3 detik) | Payload: `{ excludePeerId?: string }`. Memasukkan user ke **Atomic Match Queue** di server. Jika ada kandidat lain yang cocok di antrean, server langsung memasangkan keduanya dalam 1 operasi sinkron (tidak ada *race condition*!). |
| **Client → Server** | `match:leave` | `cancelSearch()` di klien | Menghapus user dari antrean Random Match secara instan dan mengembalikan status ke `idle`. |
| **Server → Client** | `match:found` | Response `{ matched: true }` dari polling | Dikirim ke kedua user sekaligus: `{ roomId, isInitiator: true\|false, peer: { userId, peerId, name, nim, faculty, relationshipStatus, friendshipId } }`. Hanya pihak `isInitiator: true` yang memanggil `peer.connect()` dan `peer.call()`, sehingga **masalah glare 100% hilang**. |
| **Client → Server** | `match:skip` | Paket DataChannel `{ type: 'skipped' }` *(diperkuat server)* | Memberi tahu server bahwa user menekan **Next Peer**. Server langsung meneruskan `match:partner_skipped` ke pasangan (sebagai *backup* selain DataChannel), memutus pasangan di registry, dan memasukkan keduanya kembali ke antrean (`excludePeerId` = pasangan sebelumnya). |
| **Server → Client** | `match:partner_skipped` | `conn.on('data', { type: 'skipped' })` | Memastikan *auto-requeue* tetap berjalan mulus meskipun DataChannel sempat tersendat. |
| **Client → Server** | `call:direct_invite` / `call:direct_reject` | `connectDirectlyToPeer()` langsung ke PeerJS | Memberi sinyal awal sebelum panggilan langsung dari Lobby agar status `busy` dapat ditolak seketika sebelum membuka kamera. |
| **Server → Client** | `friend:request_received` / `friend:request_responded` | Polling `/p2p/friends` tiap 15 detik | Push notifikasi real-time saat menerima permintaan pertemanan atau permintaan diterima/ditolak. |

#### Diagram Alur Random Match Baru (Socket.io Atomic Queue + PeerJS)

```mermaid
sequenceDiagram
    participant A as User A (React)
    participant S as Express + Socket.io Server
    participant B as User B (React)

    Note over A,B: Keduanya sudah terhubung Socket.io (JWT) & PeerJS (ID = NIM)
    A->>S: emit("match:join", { excludePeerId: null })
    S-->>S: Queue kosong → masukkan A (status: searching)
    B->>S: emit("match:join", { excludePeerId: null })
    S-->>S: Pop A dari Queue! Lock A & B (status: busy)
    S->>A: emit("match:found", { isInitiator: true, peer: B })
    S->>B: emit("match:found", { isInitiator: false, peer: A })

    Note over A,B: Koneksi WebRTC langsung (hanya A sebagai initiator → bebas glare!)
    A->>B: PeerJS peer.connect(B.nim) [DataChannel]
    A->>B: PeerJS peer.call(B.nim, localStream) [MediaStream]
    B->>A: incomingCall.answer(localStream)

    Note over A,B: Skenario Skip (Next Peer) — Auto-Requeue
    A->>B: DataChannel send({ type: "skipped" })
    A->>S: emit("match:skip", { partnerNim: B.nim })
    S->>B: emit("match:partner_skipped", { skippedBy: A.nim })
    Note over A: Tutup conn/call, pertahankan localStream, auto emit("match:join", { exclude: B })
    Note over B: Tutup conn/call, pertahankan localStream, auto emit("match:join", { exclude: A })
```

---

## 3. Analisis Frontend UI & Logika P2P (Blade & Vanilla JS)

### 3.1 Sistem Desain Eksisting (Sage & Ivory Theme)

Dari `public/css/app.css` dan `README.md`, USUComm memiliki identitas visual **Sage & Ivory** yang sangat rapi dan perlu dipertahankan di Tailwind CSS:

| Token | Nilai Hex | Penggunaan |
| :--- | :--- | :--- |
| `--bg` (Ivory) | `#F7F8F3` | Background utama halaman & chat box |
| `--surface` | `#E6EBDD` | Surface sekunder / aksen lembut |
| `--primary` (Sage Green) | `#52796F` | Tombol utama, bubble chat pengirim, status aktif |
| `--primary-dark` | `#42675E` | Hover tombol utama, teks alert info |
| `--secondary` | `#A3B18A` | Aksen sekunder |
| `--heading` | `#263D35` | Teks judul & heading |
| `--body` | `#65756B` | Teks deskripsi & metadata |
| `--border` | `#DCE3D6` | Border card, input, sidebar |
| Font Family | `'Plus Jakarta Sans', sans-serif` | Tipografi utama |

Layout utama (`layouts/app.blade.php`) terdiri dari:
- **Fixed Left Sidebar (`248px`, drawer di `<760px`):** Brand `USUComm`, navigasi utama (`Beranda`, `Random Match`, `Pesan`, `Teman`), navigasi personal (`Profil Saya`, `Laporan`, `Pengaturan`), serta kartu profil user + tombol Logout di bagian bawah.
- **Sticky Topbar (`68px`):** Tombol menu mobile, breadcrumb `USUComm / {PageTitle}`, badge `Campus community`.
- **Main Content (`max-w: 1280px`):** Area konten dengan alert toast global.

---

### 3.2 Arsitektur 3-State UI Transition (`matching.blade.php` & `p2p-core.js`)

Halaman Random Match (`#p2p-app`) mengimplementasikan mesin status tampilan tunggal (*Single-Page 3-State UI Transition*) yang dikontrol oleh fungsi `switchUIState(state)` dengan toggle class `.p2p-hidden` (`display: none !important`).

#### State 1: `#lobby-state` (Default Tampil)
Layout 2 kolom (`1fr 290px`, responsif 1 kolom di `≤1100px`):
- **Kolom Utama (`.p2p-lobby-main`):**
  1. **Panel Koneksi Acak (`.match-panel`):**
     - Badge status PeerJS (`#peer-connection-badge`, `#peer-connection-label`: `connecting` / `online` / `offline`).
     - Bar identitas Peer ID (`#my-peer-id` menampilkan NIM user + tombol `#btn-copy-peer-id`).
     - Stage utama (`#matchStage`): ikon `✳`, tombol CTA `#btn-random-match` (*Mulai Koneksi / Random Match*), dan teks `#matchStatus`.
  2. **Direktori Peer Aktif (`.p2p-peer-sections` — grid 2 kolom):**
     - **Peer Online (`#online-peers-count`, `#online-peers-list`):** Menampilkan nama, tag status (`Tersedia`/`Sibuk`), badge relasi (`✓ Teman` / `Menunggu Verifikasi`), fakultas · NIM, tombol aksi (`+ Add Friend` / `✓ Terima` + tombol `Hubungkan`).
     - **Teman Terverifikasi (`#saved-peers-count`, `#saved-peers-list`):** Menampilkan teman berstatus `accepted`, indikator `Online` / `Online · Sibuk` / `Offline`, tautan `💬 Chat` (`/messages?friend={nim}`), dan tombol `Call` (jika online & available).
     - Tombol header: link `♧ Kelola Teman` dan tombol `#btn-refresh-peers`.
- **Sidebar Kanan (`.p2p-lobby-side`):**
  1. **Tambah Teman Cepat (`#add-peer-form`, `#add-peer-input`, `#btn-add-peer`, `#add-peer-feedback`):** Input NIM/nama untuk langsung mengirim friend request.
  2. **Panel Privasi (`.privacy-panel`):** Checkbox `show_name_in_match` dan `show_nim_in_match` yang menyinkronkan `user_preferences`.

#### State 2: `#searching-state` (Tampil Saat Mencari / Menghubungi)
Panel terpusat (`max-width: 680px`):
- Animasi radar denyut (`.p2p-pulse-wrap`, 2 `.p2p-pulse-ring` + simbol `✳`).
- Status pencarian (`#searching-status`) & hitung mundur (`#searching-countdown` dari `15` detik untuk Random Match atau `6` detik untuk direct call).
- **Kotak Preview Kamera Lokal (`.p2p-preview-box`):**
  - `<video id="preview-video" autoplay muted playsinline>` (efek mirror `scaleX(-1)`).
  - Overlay fallback (`#preview-video-fallback`, `#preview-fallback-text`) jika kamera tidak tersedia / mode audio-only / text-only.
- Tombol `#btn-cancel-search` (`✕ Batal`) untuk membatalkan pencarian, mematikan kamera (`stopLocalStream()`), dan kembali ke `#lobby-state`.

#### State 3: `#connected-state` (Tampil Saat Terhubung P2P)
Layout *split-screen* 2 kolom (`1.25fr 0.85fr`):
- **Kolom Kiri — Video & Kontrol Panggilan (`.p2p-video-card`):**
  - Header peer lawan: `#remote-peer-name`, `#remote-peer-meta` (fakultas · NIM), badge mode koneksi (`#connection-mode-label`: `Video & Audio P2P` / `Audio & Chat P2P` / `Mode Chat Teks & File`), dan tombol pertemanan kontekstual `#btn-add-friend-connected` (`+ Add Friend` / `Menunggu Verifikasi` / `✓ Terima Pertemanan` / `✓ Berteman`).
  - **Video Stage (`.p2p-video-stage`):**
    - Remote video full-stage (`<video id="remote-video" autoplay playsinline>`) + overlay fallback (`#remote-video-fallback`) + label nama (`#remote-video-label`).
    - Local Picture-in-Picture di kanan bawah (`.p2p-local-pip`): `<video id="local-video" autoplay muted playsinline>` (mirror) + overlay fallback (`#local-video-fallback`).
  - **Controls Bar (`.p2p-controls-bar` — 4 tombol):**
    - `#btn-toggle-mic` (Mute/Unmute audio track)
    - `#btn-toggle-cam` (Matikan/Nyalakan video track)
    - `#btn-next-peer` (`↻ Next Peer` — skip & auto-requeue)
    - `#btn-end-call` (`✕ Stop / Akhiri` — kirim `bye`, matikan kamera, kembali ke Lobby)
- **Kolom Kanan — Chat Teks & Kirim File P2P (`.p2p-chat-card`):**
  - Header `Chat & Kirim File P2P` + badge `Langsung · Tanpa Server`.
  - Area pesan (`#chat-box`) mendukung bubble `.me`, `.peer`, `.system`, serta kartu file (`.p2p-file-card`) dengan preview gambar inline dan tautan unduh Blob.
  - Bar file terpilih (`#selected-file-bar`, `#selected-file-name`, `#btn-clear-file`).
  - Form kirim (`#chat-form`): tombol file (`#file-input`), input teks (`#chat-input`), tombol kirim (`#btn-send-chat`).

---

### 3.3 Halaman Pesan (`messages.blade.php` + `p2p-messages.js`) & Teman (`friends.blade.php` + `p2p-friends.js`)

1. **Halaman Pesan (`/messages`):**
   - Layout 2 panel ala WhatsApp Web (`300px 1fr`, responsif *master-detail* via class `.mobile-in-chat` di `<760px`).
   - **Sidebar Kiri:** Ringkasan jumlah teman online (`#msg-friends-summary`), filter pencarian lokal (`#msg-friend-search`), daftar teman `accepted` lengkap dengan dot status online, label `Terhubung` / `Online` / `Offline`, dan *unread counter badge* (`99+`).
   - **Panel Kanan:** Empty state (`#msg-empty-state`) vs Active chat (`#msg-active-chat`) dengan header info teman, badge status DataChannel (`#msg-conn-badge`), tombol manual `#btn-msg-reconnect`, chat box (`#direct-chat-box`), dan form kirim teks + file (maks 10 MB).
   - **Multi-Peer Connection Management:** Mengelola banyak koneksi P2P secara paralel per NIM menggunakan struktur `Map`: `connectionsByNim`, `connectTimeoutsByNim`, `watchdogsByNim`, `messagesByNim`, `unreadByNim`.
   - Mendukung deep-link query `?friend={nim}` untuk langsung memilih dan menghubungkan ke teman terkait.
2. **Halaman Teman (`/friends`):**
   - Layout 2 kolom (`1fr 290px`):
     1. **Cari Teman:** Debounced live search `300ms` ke `/p2p/users/search` dengan tombol aksi dinamis sesuai `relationship_status` (`none`, `pending_sent`, `pending_received`, `accepted`).
     2. **Permintaan Pertemanan Masuk:** Daftar request `pending` dengan tombol `✓ Terima` & `✕ Tolak`.
     3. **Daftar Teman Terverifikasi:** Filter `Semua` / `Online` / `Offline`, tombol refresh manual, dan tautan langsung `💬 Chat`.
     4. **Sidebar Ringkasan:** Statistik jumlah teman, jumlah online, dan jumlah permintaan tertunda.

---

### 3.4 Cara Kerja P2P & Penanganan Edge Case yang Harus Dipertahankan

Seluruh logika ketahanan (*resilience*) yang sudah teruji di `p2p-core.js` dan `p2p-messages.js` **wajib dipertahankan** (dan sebagian disempurnakan dengan Socket.io) saat migrasi ke React:

#### A. Protokol DataChannel P2P (`conn.send(payload)`)
Seluruh pesan dan file dikirim langsung antar browser (PeerJS `DataConnection` dengan `{ reliable: true }`) tanpa pernah menyentuh server:

| `payload.type` | Arah & Fungsi | Field Penting |
| :--- | :--- | :--- |
| `meta` | Pertukaran identitas & status media saat DataChannel terbuka | `{ user: { userId, name, nim, peerNim, faculty }, hasMedia: boolean }` (menghormati privasi `showName`/`showNim`) |
| `chat` | Pesan teks langsung | `{ text, senderName, timestamp }` |
| `file` | Transfer file biner langsung (maks **10 MB**) | `{ fileName, fileType, fileData: ArrayBuffer, fileSize, senderName, timestamp }`. Receiver mendukung parsing `Blob`, `ArrayBuffer`/`TypedArray`, dan fallback string Base64, lalu membuat `URL.createObjectURL(blob)` dan menyimpannya untuk di-`revokeObjectURL()` saat cleanup. |
| `ping` / `pong` | Heartbeat liveness tingkat DataChannel | `{ ts: Date.now() }` |
| `skipped` | Sinyal bahwa lawan menekan **Next Peer** | `{ type: 'skipped' }` |
| `bye` | Sinyal penutupan sesi secara normal (End Call / tutup tab) | `{ type: 'bye' }` |
| `busy` | Penolakan otomatis jika peer sudah berada dalam sesi panggilan lain | `{ type: 'busy' }` |

#### B. Daftar Lengkap Edge Case & Mekanisme Penanganannya

| # | Edge Case | Penanganan di Kode Laravel/JS Saat Ini | Strategi di Stack React + Socket.io |
| :---: | :--- | :--- | :--- |
| 1 | **Auto-Requeue saat Di-Skip (`Next Peer`)** | Pengirim mengirim `{ type: 'skipped' }`, mem-null-kan ref lalu menunda `close()` selama **150ms** agar paket terkirim utuh, dan memanggil `startRandomSearch(previousPeerId)`. Penerima mengeset flag `isSkippedByRemote = true` agar event `conn.on('close')` / `call.on('close')` tidak menendang balik ke Lobby, mempertahankan `localStream`, membersihkan chat, dan langsung memanggil `startRandomSearch(skippedPeerId)`. | Pertahankan protokol DataChannel `{ type: 'skipped' }` **ditambah** fallback event server `match:skip` → `match:partner_skipped`. `localStream` tetap hidup di `useMediaStream` selama transisi `connected → searching` agar kamera tidak berkedip/meminta izin ulang. |
| 2 | **Fallback Kamera & Mikrofon 3-Tingkat** | `getSafeLocalStream()` mencoba berurutan: (1) `{ video: true, audio: true }` → `video-audio`, (2) `{ video: false, audio: true }` → `audio-only`, (3) `null` → `text-only`. Dilengkapi `localStreamPromise` untuk mencegah pemanggilan `getUserMedia` ganda secara bersamaan. Jika satu pihak `hasMedia === false`, pihak yang punya media tetap memicu `initiateMediaCall()` saat menerima `meta` agar penerima tetap bisa melihat/mendengar. | Pindahkan ke custom hook `useMediaStream.js` dengan `useRef` untuk deduplikasi promise, state `mediaMode`, dan tombol toggle yang otomatis `disabled` bila track tidak tersedia. |
| 3 | **Ghost Peer & Connection Watchdog** | Timeout **6 detik** (`GHOST_WATCHDOG_MS` / `CONNECT_TIMEOUT_MS`) jika DataConnection tidak kunjung `open`. Pada Random Match ada juga batas pencarian **15 detik** (`SEARCH_MAX_TIMEOUT_MS`) agar kamera tidak menyala selamanya. | Tetap pertahankan Ghost Watchdog **6 detik** saat negosiasi WebRTC ICE/SDP gagal (misalnya NAT simetris tanpa TURN). Untuk Random Match, timeout antrean dapat dikontrol via timer di client/server (misal 15–30 detik) sebelum mematikan kamera dan kembali ke Lobby. |
| 4 | **Sudden Disconnect Watchdog (Tab Crash / Putus Internet)** | WebRTC sering lambat mendeteksi putus koneksi mendadak. Klien mengirim `{ type: 'ping' }` tiap **3 detik** (Match) / **4 detik** (Messages) dan mengecek `Date.now() - lastRemoteActivityAt > 7000ms` (Match) / `9000ms` (Messages) setiap 1–1.5 detik untuk memicu `handleRemoteDisconnect()`. | Enkapsulasi ke hook `useDataChannelWatchdog.js` (tetap diperlukan karena sifat dasar protokol WebRTC ICE/SCTP di browser). |
| 5 | **Glare Collision (Koneksi Bersamaan)** | Jika A dan B memanggil `peer.connect()` bersamaan, digunakan *lexicographical tie-breaker*: pihak dengan `myPeerId < remoteId` mempertahankan koneksi keluar dan menutup koneksi masuk. | Untuk Random Match, **100% dieliminasi** oleh flag `isInitiator` dari Socket.io. Untuk Direct Messages (`/messages`), **tetap pertahankan** tie-breaker `myNim < remoteNim` karena dua teman bisa membuka room chat bersamaan. |
| 6 | **Konflik Tab Ganda (`unavailable-id`)** | PeerJS menolak ID NIM yang sudah aktif. Kode lama melakukan 1x retry setelah 1 detik untuk mengatasi perpindahan halaman MPA `/messages` ↔ `/matching`. | Di React SPA, PeerJS hidup di `PeerProvider` global sehingga tidak ada *teardown* saat navigasi route. Jika tetap terjadi `unavailable-id` (user benar-benar membuka 2 tab browser), tampilkan modal/banner peringatan yang jelas + sinkron dengan `presence:duplicate_session` dari Socket.io. |
| 7 | **Penolakan Saat Sibuk (`busy`)** | Jika sudah `connected` dengan peer X dan ada koneksi/call masuk dari Y, kirim `{ type: 'busy' }`, tunggu 80ms lalu tutup. | Tetap pertahankan sebagai lapisan pertahanan kedua di PeerJS, sekaligus lapisan pertama ditolak lebih cepat di server Socket.io berdasarkan status `busy`. |
| 8 | **Memory Leak Media & Blob URL** | Memanggil `track.stop()` saat ke Lobby/Cancel/End Call, dan `URL.revokeObjectURL()` untuk semua file preview/download saat `clearChat()` atau `beforeunload`. | Tangani secara otomatis di cleanup `useEffect` pada `useMediaStream` dan `usePeerConnection` / `useDirectMessages`. |

---

### 3.5 Rancangan Arsitektur Komponen React & Custom Hooks

#### A. Struktur Folder Frontend (`client/src/`)

```text
client/src/
├── main.jsx
├── App.jsx                        # Router + AuthProvider + SocketProvider + PeerProvider
├── index.css                      # Tailwind CSS + @theme Sage & Ivory tokens
├── api/
│   └── axios.js                   # Instance Axios dengan baseURL & JWT interceptor
├── contexts/
│   ├── AuthContext.jsx            # State user login, preferences, login/register/logout
│   ├── SocketContext.jsx          # Satu instance Socket.io persisten lintas halaman
│   ├── PeerContext.jsx            # Satu instance PeerJS (ID = NIM) + ICE servers persisten
│   └── NotificationContext.jsx    # Global toast notification (info/success/warning/error)
├── hooks/
│   ├── useAuth.js                 # Akses AuthContext
│   ├── useSocket.js               # Subscribe/emit event Socket.io + status koneksi
│   ├── useMediaStream.js          # Akuisisi kamera/mic 3-tier fallback, toggleMic, toggleCam, stopStream
│   ├── useDataChannelWatchdog.js  # Ping 3-4s & liveness timeout 7-9s
│   ├── usePeerConnection.js       # Mesin state Random Match (lobby|searching|connected), skip auto-requeue, ghost watchdog, media call & chat
│   ├── useDirectMessages.js       # Multi-peer Map DataChannel untuk Direct Chat (/messages), unread counts, glare handling
│   └── useFriends.js              # Data teman, incoming requests, search users + sinkronisasi real-time via Socket.io
├── components/
│   ├── layout/
│   │   ├── AppShell.jsx           # Sidebar (desktop/mobile drawer) + Topbar + Outlet
│   │   ├── Sidebar.jsx
│   │   ├── Topbar.jsx
│   │   └── ProtectedRoute.jsx     # Guard autentikasi & redirect /login
│   ├── common/
│   │   ├── NotificationBanner.jsx
│   │   ├── StatusPill.jsx         # Online / Connecting / Offline badge
│   │   └── UserAvatar.jsx         # Avatar inisial atau foto + online indicator dot
│   ├── matching/
│   │   ├── MatchRoom.jsx          # Orchestrator 3-State UI (Lobby / Searching / Connected)
│   │   ├── LobbyView.jsx          # Kartu Peer ID, CTA Random Match, Direktori Peer, Quick Add Friend, Privasi
│   │   ├── PeerDirectory.jsx      # Tab/Kolom Peer Online & Teman Terverifikasi
│   │   ├── QuickAddFriendCard.jsx # Form tambah teman via NIM/nama di sidebar Lobby
│   │   ├── PrivacyControlCard.jsx # Toggle show_name_in_match & show_nim_in_match
│   │   ├── SearchingView.jsx      # Pulse animation, countdown, local preview video, tombol Batal
│   │   ├── ConnectedView.jsx      # Split-screen VideoContainer + ChatSidebar
│   │   ├── VideoContainer.jsx     # Remote full video + Local PiP + fallback overlays + header peer & tombol Add Friend
│   │   ├── MediaControlsBar.jsx   # Mute Mic, Toggle Cam, Next Peer (Skip), End Call
│   │   └── ChatSidebar.jsx        # P2P text & file chat (bubble, image preview, file attachment 10MB)
│   ├── messages/
│   │   ├── FriendChatSidebar.jsx  # Daftar teman accepted, filter, status online/terhubung, unread badge
│   │   └── DirectChatWindow.jsx   # Header koneksi P2P + tombol Reconnect + reusable message list & input
│   └── friends/
│       ├── FriendSearchBox.jsx    # Debounced search (300ms) + tombol status relasi dinamis
│       ├── FriendRequestsList.jsx # Permintaan masuk (Terima / Tolak)
│       ├── FriendList.jsx         # Daftar teman terverifikasi + filter all/online/offline
│       └── FriendsSummaryCard.jsx # Statistik teman, online, pending
└── pages/
    ├── LandingPage.jsx
    ├── LoginPage.jsx
    ├── RegisterPage.jsx
    ├── DashboardPage.jsx
    ├── MatchingPage.jsx           # Membungkus <MatchRoom />
    ├── MessagesPage.jsx           # Halaman Direct P2P Chat (/messages?friend=NIM)
    ├── FriendsPage.jsx            # Halaman Kelola Teman (/friends)
    ├── ProfilePage.jsx            # Profil, edit profil & verifikasi KTM
    └── SettingsPage.jsx           # Tab Privasi, Akun, Notifikasi, Keamanan
```

#### B. Pemetaan Tanggung Jawab Custom Hooks Utama

1. **`useSocket.js` & `SocketContext.jsx`:**
   - Membuka koneksi Socket.io saat `AuthContext` memiliki token valid (`auth: { token }`).
   - Memelihara state global `isSocketConnected`, `onlinePeers`, `onlineFriendIds`, serta `duplicateSessionError`.
   - Otomatis mendengarkan event `presence:peers_update`, `presence:friend_status`, `friend:request_received`, dan `friend:request_responded`.
2. **`useMediaStream.js`:**
   - Ekspos: `{ localStream, mediaMode, isMicMuted, isCamOff, acquireStream, stopStream, toggleMic, toggleCam }`.
   - Menerapkan fallback berjenjang `video-audio` → `audio-only` → `text-only` + deduplikasi request paralel.
   - Menggunakan callback ref / `useEffect` agar `<video>` di `SearchingView` dan `VideoContainer` selalu sinkron dengan `srcObject` tanpa manipulasi DOM manual.
3. **`usePeerConnection.js` (Pengganti `p2p-core.js`):**
   - Mengelola state mesin 3 tahap: `uiState` (`'lobby' | 'searching' | 'connected'`), `remotePeer`, `remoteStream`, `messages`, `countdown`.
   - Menghubungkan event Socket.io (`match:found`, `match:partner_skipped`) dengan PeerJS (`peer.connect`, `peer.call`, `peer.on('connection')`, `peer.on('call')`).
   - Mengenkapsulasi `startRandomSearch(excludePeerId)`, `connectDirectly(peer)`, `cancelSearch()`, `nextPeer()`, `endCall()`, `sendTextMessage()`, `sendFile()`.
   - Mengintegrasikan `useDataChannelWatchdog` (3s ping / 7s timeout) dan Ghost Peer timeout (6s).
4. **`useDirectMessages.js` (Pengganti `p2p-messages.js`):**
   - Mengelola `Map` koneksi per NIM (`connectionsRef`), riwayat chat in-memory per teman (`messagesByNim`), dan `unreadByNim`.
   - Karena `PeerContext` hidup di level aplikasi, koneksi direct chat tidak lagi terputus saat user membuka halaman lain lalu kembali ke `/messages`!

#### C. Struktur Folder Backend (`server/src/`)

```text
server/
├── prisma/
│   ├── schema.prisma
│   └── seed.js                    # Migrasi dari DatabaseSeeder.php (Super Admin + 5 mahasiswa dummy)
├── src/
│   ├── index.js                   # Bootstrap HTTP Server, Express, Socket.io & opsional ExpressPeerServer
│   ├── app.js                     # Konfigurasi Express (CORS, helmet, morgan, JSON parser, routes, error handler)
│   ├── config/
│   │   ├── env.js                 # Validasi & eksport environment variables
│   │   └── prisma.js              # Singleton PrismaClient + helper serialize BigInt
│   ├── middleware/
│   │   ├── auth.middleware.js     # Verifikasi JWT & cek status akun (pengganti EnsureActiveAccount)
│   │   └── error.middleware.js    # Centralized JSON error handler
│   ├── routes/
│   │   ├── auth.routes.js         # /api/auth/*
│   │   ├── user.routes.js         # /api/profile, /api/settings, /api/users/search, /api/webrtc/config
│   │   └── friend.routes.js       # /api/friends/*
│   ├── controllers/
│   │   ├── auth.controller.js
│   │   ├── user.controller.js
│   │   └── friend.controller.js
│   ├── services/
│   │   ├── presence.service.js    # In-memory Map<userId, { socketId, nim, peerId, status, user }>
│   │   ├── matchmaking.service.js # Atomic Random Match Queue (join, leave, pair, skip)
│   │   └── friendship.service.js  # Query relasi 2 arah & pengayaan status online real-time
│   └── sockets/
│       ├── index.js               # JWT handshake middleware + registrasi handler
│       ├── presence.socket.js     # presence:register, presence:update_status, disconnect cleanup
│       └── match.socket.js        # match:join, match:leave, match:skip, call:direct_invite
├── .env.example
└── package.json
```

> **Bonus Arsitektur — Self-Hosted PeerServer:** Di `server/src/index.js`, Anda dapat menambahkan package npm `peer` (`ExpressPeerServer`) dan me-mount-nya di endpoint `/peerjs` pada server Express yang sama. Keuntungannya: aplikasi tidak lagi bergantung pada server cloud gratis `0.peerjs.com` yang sering *rate-limit* atau *timeout* saat demo/presentasi.

---

## 4. Step-by-Step Execution Plan (Inisialisasi `server` & `client`)

Strategi migrasi ini menerapkan pola **Side-by-Side Coexistence**: kode Laravel di root proyek tetap utuh sebagai referensi, sementara aplikasi baru dibangun di dua folder terpisah (`server/` dan `client/`).

> **Prasyarat Environment:** Node.js ≥ 20 (terdeteksi di mesin ini: `v22.22.1`, npm `9.2.0`) dan layanan MySQL aktif dengan database `usucomm`.

### Tahap 0: Persiapan Struktur Workspace

Jalankan dari root proyek (`/home/deezg/CODE/TUBES_KDJK/USUComm`):

```bash
# Buat folder kerja baru tanpa menyentuh file Laravel eksisting
mkdir -p server client
```

---

### Tahap 1: Inisialisasi Backend (`server/` — Express + Socket.io + Prisma MySQL)

#### 1.1 Inisialisasi `package.json` & Instalasi Dependensi

```bash
cd server
npm init -y
```

Instal paket produksi & pengembangan (menggunakan `prisma@6` agar kompatibel stabil dengan konfigurasi standar MySQL `schema.prisma`):

```bash
# Paket runtime utama
npm install express socket.io @prisma/client@6 cors helmet morgan dotenv bcryptjs jsonwebtoken zod multer peer

# Paket development
npm install -D prisma@6 nodemon
```

#### 1.2 Buat Struktur Direktori & File Konfigurasi Backend

```bash
mkdir -p src/{config,middleware,routes,controllers,services,sockets} prisma uploads/avatars
```

Inisialisasi Prisma dengan provider MySQL:

```bash
npx prisma init --datasource-provider mysql
```

#### 1.3 Konfigurasi `.env` & `.env.example` di `server/`

Sesuaikan `server/.env` dengan kredensial MySQL Anda (gunakan database baru `usucomm_v2` untuk pengujian bersih, atau `usucomm` jika ingin langsung berbagi database dengan Laravel):

```env
PORT=5000
NODE_ENV=development
CLIENT_ORIGIN=http://localhost:5173

# Koneksi MySQL (format Prisma)
DATABASE_URL="mysql://root:@127.0.0.1:3306/usucomm_v2"

# Autentikasi JWT
JWT_SECRET="ganti_dengan_secret_acak_minimal_32_karakter"
JWT_EXPIRES_IN="7d"

# Konfigurasi ICE Servers (STUN / TURN)
WEBRTC_STUN_URL="stun:stun.l.google.com:19302"
WEBRTC_TURN_URL=""
WEBRTC_TURN_USERNAME=""
WEBRTC_TURN_CREDENTIAL=""
```

#### 1.4 Konfigurasi Script di `server/package.json`

Tambahkan `"type": "module"` (opsional, direkomendasikan untuk ES Modules modern) dan skrip berikut ke `server/package.json`:

```json
{
  "type": "module",
  "scripts": {
    "dev": "nodemon src/index.js",
    "start": "node src/index.js",
    "prisma:generate": "prisma generate",
    "prisma:migrate": "prisma migrate dev",
    "prisma:studio": "prisma studio",
    "prisma:seed": "node prisma/seed.js"
  }
}
```

#### 1.5 Generate Prisma Client & Jalankan Migrasi Database

Setelah menyalin skema pada Bagian 1.3 ke `server/prisma/schema.prisma`:

```bash
# Validasi sintaks skema Prisma
npx prisma validate

# Jalankan migrasi awal (jika memakai database baru usucomm_v2)
npx prisma migrate dev --name init_usucomm_p2p

# ATAU jika langsung menyambung ke database MySQL Laravel yang sudah berisi tabel:
# npx prisma db pull   (opsional untuk verifikasi sinkronisasi)
# npx prisma generate
```

---

### Tahap 2: Inisialisasi Frontend (`client/` — Vite + React + Tailwind CSS)

Kembali ke root proyek, lalu buat aplikasi React menggunakan Vite:

```bash
cd ..
npm create vite@latest client -- --template react
cd client
npm install
```

#### 2.1 Instalasi Tailwind CSS v4 (Vite Plugin) & Dependensi Aplikasi

```bash
# Tailwind CSS v4 + plugin Vite resmi (tanpa perlu konfigurasi PostCSS manual)
npm install -D tailwindcss @tailwindcss/vite

# Routing, HTTP Client, Real-time Socket.io, P2P WebRTC, dan Ikon UI
npm install react-router-dom axios socket.io-client peerjs lucide-react
```

#### 2.2 Konfigurasi Vite Plugin & Dev Proxy (`client/vite.config.js`)

Tambahkan plugin `tailwindcss()` dan proxy `/api`, `/socket.io`, serta `/peerjs` menuju backend Express (`http://localhost:5000`) agar bebas masalah CORS saat pengembangan lokal:

```js
import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
  plugins: [react(), tailwindcss()],
  server: {
    port: 5173,
    proxy: {
      '/api': { target: 'http://localhost:5000', changeOrigin: true },
      '/socket.io': { target: 'http://localhost:5000', ws: true },
      '/peerjs': { target: 'http://localhost:5000', ws: true },
      '/uploads': { target: 'http://localhost:5000', changeOrigin: true },
    },
  },
});
```

#### 2.3 Setup Tema Sage & Ivory di `client/src/index.css`

Daftarkan warna dan font eksisting USUComm ke Tailwind v4 `@theme`:

```css
@import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');
@import "tailwindcss";

@theme {
  --font-sans: 'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif;
  --color-ivory: #f7f8f3;
  --color-surface: #e6ebdd;
  --color-sage: #52796f;
  --color-sage-dark: #42675e;
  --color-sage-soft: #edf2e9;
  --color-olive: #a3b18a;
  --color-heading: #263d35;
  --color-body: #65756b;
  --color-border-soft: #dce3d6;
}
```

#### 2.4 Buat Struktur Folder Sumber & `.env` di `client/`

```bash
mkdir -p src/{api,contexts,hooks,pages} \
         src/components/{layout,common,matching,messages,friends}
```

Buat `client/.env`:

```env
VITE_API_BASE_URL=http://localhost:5000/api
VITE_SOCKET_URL=http://localhost:5000
VITE_PEER_HOST=localhost
VITE_PEER_PORT=5000
VITE_PEER_PATH=/peerjs
```

---

### Tahap 3: Checklist Verifikasi Sebelum Penulisan Kode Fitur

Jalankan verifikasi berikut di dua terminal terpisah setelah inisialisasi selesai:

1. **Terminal 1 (Backend):**
   ```bash
   cd server
   npm run dev
   ```
   Pastikan Express berjalan di `http://localhost:5000`, endpoint `GET /api/health` merespons `{ "ok": true }`, dan koneksi MySQL Prisma terhubung tanpa error.
2. **Terminal 2 (Frontend):**
   ```bash
   cd client
   npm run dev
   ```
   Pastikan Vite berjalan di `http://localhost:5173` dan utility class Tailwind tema Sage & Ivory (`bg-ivory text-heading`) ter-render dengan benar.
3. **Urutan Implementasi Kode yang Disarankan (Sprint Plan):**
   - **Sprint 1 — Fondasi Auth & Layout:** REST Auth (`/api/auth/*`), `AuthContext`, `AppShell`, `LoginPage`, `RegisterPage`, `DashboardPage`, `ProfilePage`, `SettingsPage`.
   - **Sprint 2 — Real-Time Presence & Pertemanan:** `presence.service.js`, `presence.socket.js`, REST `/api/friends/*` & `/api/users/search`, `SocketContext`, `PeerContext`, `FriendsPage`.
   - **Sprint 3 — Core Random Match P2P:** `matchmaking.service.js`, `match.socket.js`, `useMediaStream`, `useDataChannelWatchdog`, `usePeerConnection`, dan 3-State UI `MatchRoom` (`LobbyView`, `SearchingView`, `ConnectedView`, `VideoContainer`, `ChatSidebar`).
   - **Sprint 4 — Direct P2P Chat (`/messages`):** `useDirectMessages`, `FriendChatSidebar`, `DirectChatWindow`, sinkronisasi query `?friend={nim}`, serta uji lintas tab & lintas perangkat (termasuk skenario Skip Auto-Requeue, Fallback Kamera, Ghost Peer, dan Putus Mendadak).
   - **Sprint 5 *(Opsional)* — Moderasi & Admin:** Migrasi `reports`, `student_verifications`, `user_restrictions`, `ban_appeals`, dan panel admin.
