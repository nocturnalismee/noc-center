# Tinjauan UI/UX NOC Center — 2 Januari 2027

- **Repo**: `noc-center` — Laravel 13, Blade + Livewire, Tailwind 4, Chart.js 4.6
- **Commit acuan**: `8d20e14`
- **Metode**: reviu statis kode + **verifikasi aplikasi berjalan di browser** (Chromium/Playwright, server lokal `127.0.0.1:8000`, build aset Vite, SQLite lokal, 12 server contoh + riwayat 60 menit + alert). Tangkapan layar diambil di 1440, 1024, 768, dan 390px (terang/gelap untuk beberapa halaman utama).
- **Batasan verifikasi**: suite otomatis yang sudah ada tidak diulang dalam sesi ini; audit kontras terukur, pembaca layar nyata, gestures, reduced-motion runtime, dan data ekstrem panjang belum diuji. Skor di bawah bersifat indikatif.

---

## 1. Ringkasan eksekutif

NOC Center punya **fondasi visual dan disiplin desain yang kuat**: token terang/gelap konsisten, halaman tenang dan padat, tabel menjadi fokus, form tertata, serta perhatian nyata pada aksesibilitas dan reduced-motion. Arah "operations ledger, not dashboard product" terasa, bukan sekadar tertulis di dokumen.

Verifikasi browser mengonfirmasi masalah utama bukan estetika, melainkan **kepercayaan operator pada kesegaran data** dan **efisiensi alur kerja operasional**:

1. Halaman masuk menampilkan status palsu **“All systems operational”** tanpa pengecekan kesehatan maupun waktu terakhir cek.
2. Konsol tidak menampilkan indikator freshness/connection di dashboard. Data `data-realtime-status="unavailable"` hanya ada di DOM; tidak ada teks “diperbarui pukul …”, dan kegagalan polling/realtime hanya ditulis ke `console.error`.
3. **Di dashboard 1440px tabel benar-benar terpotong**: wrapper tabel 742px sementara tabel dipaksa `min-w-[1040px]`, sehingga kolom Last sample dan Issues tidak terlihat tanpa scroll horizontal. Di halaman Servers tablet 768/1024 juga terjadi hal yang sama (semua 10 kolom, termasuk Provider).
4. Alerts belum memakai **master–detail** di desktop: daftar dan detail adalah route terpisah; membuka alert mengganti halaman penuh. Detail alert menampilkan `Server_offline`/`server_offline` mentah.
5. Target sentuh mobile di bawah 44px (ikon topbar 36px, nav 36px, select 32px, tombol alert 40px, revoke 32px) dan tidak ada state pressed.
6. Toggle tema di detail server memicu **6 request series tambahan** (6 → 12) dan chart di-mount ulang; grafik Load & Network memang memakai sumbu ganda (kiri 0–1.4, kanan 0–2.86 MB/s).

### Skor indikatif (pasca-verifikasi browser)

| Area | Skor | Inti penilaian |
|---|---:|---|
| Fondasi visual & sistem token | 8,5/10 | Sangat sesuai arah desain; terang/gelap setara; hairline dan tipografi konsisten |
| Arsitektur informasi & navigasi | 6,0/10 | Rapi, tetapi pencarian ganda, tabel dashboard terpotong, sidebar tanpa sinyal |
| Kepercayaan & kesegaran data | 5,0/10 | Status login palsu; tidak ada freshness/kegagalan polling yang terlihat |
| Alur alert & tindak lanjut | 5,5/10 | Isi detail kuat, tetapi tidak master–detail; label rule mentah; konfirmasi tidak konsisten |
| Form & onboarding server | 7,0/10 | Form create baik; token reveal punya dua CTA primary, checklist tidak nyata |
| Responsif & target sentuh | 5,0/10 | Kartu mobile rapi tanpa overflow, tetapi tabel desktop terpotong & target sentuh kecil |
| Motion & umpan balik interaksi | 6,5/10 | Reduced-motion dipatuhi; tidak ada pressed state; toggle tema fetch ulang chart |
| Aksesibilitas | 7,5/10 | Skip link, focus ring, aria-sort, focus trap, live region copy sudah ada; semantik toggle & fokus error bolong |

**Kesimpulan indikatif: ±6,6/10** — fondasi visual kelas produksi, tetapi belum cukup dapat dipercaya sebagai konsol operasi 24/7 tanpa perbaikan freshness, tabel dashboard, alur alert, dan ergonomi mobile.

---

## 2. Yang sudah kuat

- **Kesetiaan pada arah desain.** Warna netral, aksen semantik, angka tabular rata kanan, hairline, dan tipografi padat sesuai `DESIGN.md` §1. Mode gelap benar-benar netral hitam, bukan navy.
- **Summary strip tanpa kartu** dengan pemisah 1px; di 390px terukur menjadi 2 kolom (178.5px + 178.5px), tanpa overflow horizontal.
- **Tabel**: `aria-sort`, panah arah, caption, status dot + label, angka monospace rata kanan, sel kosong memakai em dash; di <768 tabel berubah menjadi kartu dan tetap tanpa body overflow (390/390).
- **Aksesibilitas struktural**: skip link, satu `h1` per halaman (terverifikasi di 10 halaman), focus ring 2px, pre-paint theme script, `prefers-reduced-motion` mematikan transisi/animasi global, drawer memiliki inert + focus trap + Escape + restore focus (kode), menu akun mendukung panah/Home/End/Escape.
- **Chart**: ringkasan teks, nilai terbaru/min/maks, tabel data `<details>`, celah `—`, state error + tombol coba lagi, serta update serial mempertahankan plot sebelumnya saat refresh panel.
- **Form create server**: label 11px uppercase, helper, `aria-describedby`, `aria-invalid`, penanda wajib 3px, toggle 36×20, review step, tombol aksi sticky. Alur create → review → token reveal berhasil diuji end-to-end.
- **Alert settings**: grup aturan `<details>`, grup invalid otomatis terbuka dan difokuskan, sticky save, status changes `role=status`; pesan validasi Resolve juga mengisi `aria-invalid` pada textarea.
- **Live region copy sudah lengkap**: ketiga halaman yang memiliki tombol copy (agent guide, waiting, token reveal) masing-masing telah memiliki `#copy-status` dengan `role=status` dan `aria-live=polite` — tidak ada halaman copy tanpa live region.

---

## 3. Temuan berdasarkan prioritas

Prioritas: **P0** = merusak kepercayaan atau keputusan operasional; **P1** = menghambat alur utama atau melanggar kontrak penting; **P2** = polish/aksesibilitas/konsistensi.

### P0 — harus diperbaiki segera (kepercayaan operator)

#### P0.1 Status sistem palsu di halaman masuk — TERKONFIRMASI DI BROWSER
- **Bukti**: `layouts/guest.blade.php:73` selalu merender `<x-status state="online" label="All systems operational" />`. Di browser (1440px) footer menampilkan “All systems operational”, “NOC Center v1.2.2”, “UTC in storage · Asia/Jakarta display” — tanpa waktu cek terakhir. Tidak ada health request yang dilakukan.
- **Dampak**: operator melihat status hijau meski aplikasi/antrean/agent bermasalah. Ini merusak kepercayaan pada seluruh konsol.
- **Perbaikan**: hubungkan ke health endpoint nyata; tampilkan `Terakhir dicek 09:44 WIB`; jika health check belum ada, hapus badge status dan tampilkan hanya versi + zona waktu.

#### P0.2 Tidak ada indikator freshness, koneksi, atau kegagalan polling/realtime — TERKONFIRMASI DI BROWSER
- **Bukti**: di dashboard 1440px tidak ada teks waktu pembaruan/“data as of”/status live di area utama (`timeHints` kosong). `html[data-realtime-status]` bernilai `unavailable` (karena realtime nonaktif), tetapi tidak ada elemen UI yang menampilkannya. Detail server menampilkan `Data as of 02 Jan 2027 09:44:57 WIB`, dashboard tidak. `realtime.js:59` dan `realtime-refresh.js:24` hanya `console.error`.
- **Dampak**: operator tidak bisa membedakan data segar dari tabel beku. Pada insiden nyata, dashboard yang diam adalah dashboard yang berbahaya.
- **Perbaikan**:
  - Baris tenang di header/tabel: `Diperbarui 09:44:57 WIB · polling 30 dtk` + status `Live` / `Polling` / `Terputus`.
  - Ambang basi (mis. 2× interval): `Data mungkin basi — terakhir diperbarui 09:40 WIB`, diumumkan hanya saat status berubah.
  - Peringatan non-blocking + `Coba lagi` saat polling/realtime gagal; jangan hanya console.
  - Samakan tampilan freshness di dashboard dan halaman daftar.

### P1 — penting untuk alur operasi

#### P1.1 Alerts belum master–detail di desktop — TERKONFIRMASI DI BROWSER
- **Bukti**: `/alerts` hanya tabel daftar lebar penuh; klik baris menuju `/alerts/{id}` sebagai halaman baru. Detail memakai grid terukur `676px 420px` pada 1440px — pane 420px, bukan 492px seperti `DESIGN.md` §6.7; grid 420px hanya aktif pada `xl` sehingga di 1024–1279 aksi turun ke bawah konten.
- **Dampak**: membuka alert menghilangkan daftar, filter, dan posisi baca; triage beruntun lambat.
- **Perbaikan**: master list + pane detail ≥1024px (492px), pilih via query/route nested, pertahankan filter/scroll, navigasi panah; <1024 tetap route penuh. Pertahankan aksi terlihat (sticky di pane).

#### P1.2 Target sentuh dan umpan balik pressed belum memadai — TERUKUR DI BROWSER
- **Bukti CSS**: `.nav-link` min-height 36px, `.primary-button`/`.secondary-button` 40px, tidak ada aturan `:active`; `@media (pointer: coarse)` hanya memperbesar `.tab`, `.copy-button`, dan pseudo-hit-area ikon/akun.
- **Bukti browser (390px, touch context)**: tombol topbar (tema, suara, akun) 36×36; nav drawer tinggi 36; `Add server` tinggi 40; select provider 32; input filter 36; `Acknowledge`/`Resolve alert` tinggi 40; `Rotate token` 40; `Revoke` 32; aksi `Edit`/`Reset password`/`Delete` di Users hanya 18px tinggi (teks 12px). Di desktop, copy button token 36px, clear Telegram 36px, simpan retention 36px.
- **Dampak**: mudah meleset di tablet/ponsel saat insiden; tidak ada respons visual saat ditekan.
- **Perbaikan**: coarse/≤767px: hit area ≥44×44px untuk semua kontrol interaktif (boleh visual 36–40 dengan pseudo-area); tambah `:active` berbasis `surface-3`/opacity ≤120ms tanpa layout shift; bungkus hover dengan `@media (hover: hover)`; ubah aksi baris Users menjadi tombol ikon/menu.

#### P1.3 Dua pencarian berbeda + topbar hilang di tablet — TERKONFIRMASI DI BROWSER
- **Bukti**: pada 1440px dashboard **dan** halaman Servers ada dua input terlihat bersamaan: “Search servers” (212px, topbar) dan “Filter name, hostname, IP, label” (280px, toolbar). Di 1024px topbar search masih terlihat; di 768px topbar search hilang sementara rail 64px tetap menampilkan tabel desktop. Hint Ctrl K hanya fokus input.
- **Dampak**: dua kotak dengan cakupan/perilaku berbeda membingungkan; di 768–1023 tidak ada pencarian global.
- **Perbaikan**: satu model mental — topbar = pencarian fleet (tampil ≥768), toolbar = “Filter daftar ini”; sinkronkan query `q` atau hilangkan duplikat; jangan tampilkan hint Ctrl K bila tidak ada command palette yang jelas.

#### P1.4 Grafik sumbu ganda + toggle tema me-refetch chart — TERKONFIRMASI DI BROWSER
- **Bukti**: `ServerDetailPresenter` `load-network` memakai `'unit' => 'mixed'`: Load di `y` (kiri 0.00–1.40), Network rx/tx di `y1` (kanan 0 B/s–2.86 MB/s) — terlihat di screenshot dan melanggar `DESIGN.md` §12 (no dual axes). Saat toggle tema di detail server, request `/series` bertambah dari 6 menjadi 12; chart loading ulang.
- **Dampak**: perbandingan tren Load vs Network menyesatkan; ganti tema menimbulkan flicker, beban jaringan, dan kehilangan state interaksi.
- **Perbaikan**: pisahkan Load dan Network menjadi dua chart satu-sumbu; saat tema berubah perbarui warna/opsi Chart.js dari CSS variable tanpa fetch ulang, lalu `chart.update('none')`. Tambah test: toggle tema = 0 request series.

#### P1.5 Tabel server terpotong: dashboard di 1440, tablet di 768/1024 — TERUKUR DI BROWSER
- **Bukti terukur**:

| Halaman / viewport | Wrapper clientWidth | Table width | Yang terlihat |
|---|---:|---:|---|
| Dashboard 1440 | 742 | 1040 | Kolom Mail queue terpotong; Last sample & Issues tersembunyi |
| Servers 1024 | 734 | 1040 | 10 kolom, wajib scroll horizontal |
| Servers 768 | 670 | 1040 | 10 kolom (Status…Load), wajib scroll horizontal; rail 64px |
| Servers 390 | 390 (body) | kartu | Tidak ada body overflow; kartu mobile tampil |

- **Penyebab**: `server-table.blade.php:89` `min-w-[1040px] table-fixed` + 10 kolom termasuk **Provider** (baris 99) dan **Mail queue** (112); dashboard memakai grid dua kolom (tabel + rail Open alerts 340px). `DESIGN.md` §6.6 menempatkan Provider/lokasi di detail/filter; §7 meminta 6 kolom di 768–1023 dan 9 kolom ≥1280. Sel CPU/Mem/Disk juga memuat bilah penggunaan 1px yang mendekati gauge.
- **Dampak**: informasi penting (last sample, issues) tidak terlihat sekilas di layar utama 1440; di tablet harus menggeser tabel. Ini merusak prinsip "scan, compare".
- **Perbaikan**: kurangi ke 9 kolom ≥1280 (tanpa Provider), 6 kolom di 768–1023; di dashboard jangan paksa tabel 10 kolom di samping rail — entah ringkas kolom, atau ubah komposisi agar tabel mendapat lebar penuh. Evaluasi bilah penggunaan; pertahankan angka persen saja agar tenang.

#### P1.6 Sidebar kehilangan sinyal dan memiliki false affordance — TERKONFIRMASI DI BROWSER
- **Bukti**: sidebar menampilkan Dashboard, Servers, Alerts, Activity, Settings, Users — tanpa hitungan Server/Alert dan tanpa Audit log (tidak ada route audit). Footer adalah `<div class="sidebar-footer">` non-interaktif berisi “Rani Kusuma / Administrator” + chevron-down yang terlihat bisa diklik; akun hanya dibuka dari inisial `RK` di topbar. Rail collapsed hanya memakai `title`/`aria-label` native.
- **Dampak**: tidak ada ringkasan alert kritis sekilas; chevron menipu; navigasi audit tidak sesuai kontrak.
- **Perbaikan**: jadikan footer tombol menu akun atau hapus chevron; tambahkan count dari data ringan bersama; tooltip rail hover + focus; klarifikasi Activity vs Audit log.

#### P1.7 Alur token reveal berulang dan belum tuntas — TERKONFIRMASI END-TO-END
- **Bukti (uji create server baru `qa-demo-01` → review → create)**:
  - Halaman `/servers/{id}/token-reveal` menampilkan dua primary CTA ke tujuan sama: “View server” (atas) dan “Open server” (bawah), keduanya `href="/servers/{id}"`; plus “Waiting for first sample” (sekunder) ke `/waiting` dan tautan kecil “Manage tokens” yang ternyata juga menuju halaman server.
  - Kotak token terukur **70px** (bukan 56px seperti §6.9); copy button 36px.
  - Checklist 3 item tampil unchecked dan hanya checkbox native (`data-install-check`), tanpa persistensi/deteksi JS; padahal teks meminta “Keep this page open” dan menjanjikan halaman menunggu sampel pertama.
  - Halaman waiting berhasil menampilkan polling status, tetapi halaman token reveal sendiri tidak menunggu sample.
- **Dampak**: dua CTA utama berkonflik; checklist tidak mencerminkan progres nyata; operator harus menebak langkah berikutnya.
- **Perbaikan**: satu primary di akhir; hubungkan checklist ke polling status `waiting` (langkah “Wait for first sample” otomatis completed) atau simpan state per server; tinggi kotak token 56px; gunakan page-header bersama; sembunyikan/alias tautan yang tidak unik.

#### P1.8 Konfirmasi destruktif tidak konsisten
- **Bukti**: `settings/alert-settings.blade.php:372` satu-satunya `wire:confirm="Clear the Telegram bot token?"` (dialog native); revoke token/hapus user/deleted server memakai inline typed confirm. `servers/tokens.blade.php:19` tombol “Rotate token” langsung `wire:click="rotate"` tanpa konfirmasi, dan tombol Revoke di 32px.
- **Dampak**: dialog native keluar dari bahasa visual/a11y; rotate berisiko memutus token tanpa penjelasan dampak/grace period.
- **Perbaikan**: satu pola konfirmasi inline/modal untuk semua aksi destruktif dengan nama objek + konsekuensi; tambahkan konfirmasi rotate yang menjelaskan grace period; hapus `wire:confirm`.

### P2 — pengalaman, konsistensi, dan aksesibilitas

| # | Temuan | Bukti | Rekomendasi |
|---|---|---|---|
| P2.1 | Semantik toggle tema kontradiktif | Di browser: `aria-label="Switch to dark theme"` + `aria-pressed="false"`; setelah diklik label menjadi “Switch to light theme” + pressed true (`layouts/app.blade.php:218–220`, guest sama) | Nama tetap “Dark theme”/“Tema gelap” + `aria-pressed` sesuai state; atau tombol aksi dengan label dinamis tanpa `aria-pressed` |
| P2.2 | Detail alert menampilkan rule key mentah | Di browser: heading “Server_offline”, metadata “server_offline on backup-01”, tabel State “Rule: server_offline” (`alerts/show.blade.php:54,163`) | Gunakan `AlertRule::label()`/`ruleLabel` yang sama dengan Alert settings |
| P2.3 | Validasi Resolve tidak memindahkan fokus | Klik “Resolve alert” tanpa catatan: `aria-invalid="true"` terpasang di `#resolution_note`, tetapi `document.activeElement` tetap `BODY` | Fokus ke textarea + `aria-describedby` error; pola `data-error-focus` sudah ada di alert settings |
| P2.4 | Tab anchor Alert settings tanpa scroll-spy | Setelah digulir ke bagian Telegram (scrollY 935), `aria-current="location"` masih di Rules, Email/Telegram null | Perbarui aktif via IntersectionObserver/scroll, atau tegaskan bahwa tab hanya navigasi |
| P2.5 | Durasi “Copied” 1,5 dtk vs kontrak 2 dtk | `resources/js/app.js:331–336` (live region copy sendiri sudah benar dan ada di semua halaman copy) | Samakan durasi 2000ms |
| P2.6 | Ringkasan strip detail server tidak live; teks “Data as of” terpisah | `servers/show.blade.php:92` tanpa `:live`; di browser `[data-live-value]` = 0 di detail; dashboard live | Aktifkan pola live yang sama di detail; kelompokkan timestamp dengan heading/chart |
| P2.7 | Aktivitas: metadata hanya key; ringkasan filter panjang | `livewire/activity/index.blade.php`; kontrol filter 36px | Tampilkan key=value aman/redaksi berlabel; ringkas summary; naikkan target ke 44px |
| P2.8 | Form edit Placement tanpa helper/`aria-describedby` seperti create | `livewire/servers/edit.blade.php` vs `create.blade.php` | Ekstrak komponen field bersama atau lengkapi atribut |
| P2.9 | State loading awal belum memakai skeleton setelah 300ms | Komponen chart memakai overlay teks; tidak ada komponen skeleton | Evaluasi di browser; tambahkan skeleton hanya untuk panel yang tertunda >300ms tanpa layout shift |
| P2.10 | Chart error generik tanpa sebab | Pesan “Chart data could not be loaded.” + retry | Sertakan penyebab singkat bila tersedia; pertahankan retry dan data terakhir |
| P2.11 | Drawer mobile berbasis transisi CSS, belum gestur/dapat diinterupsi; overlay akun memakai timer 140ms | CSS/JS layout/`ui.js` | Tambahkan swipe-to-close opsional; pastikan bisa dibatalkan di tengah animasi; review timer |
| P2.12 | Ketidaksesuaian kecil: body 14px vs 13px; judul login 28px vs 24px (terukur `h1.text-[28px]`); brand login tile N vs sidebar 3 bar | `app.css:142`, `auth/login.blade.php`, guest/app layout | Samakan skala tipografi & varian logo sesuai breakpoint |
| P2.13 | Bell count belum menangani >99; versi fallback hardcode `v1.2.0` di guest | `alerts/alert-bell.blade.php`; `guest.blade.php` | Clamp `99+`, `aria-label` jumlah penuh; ambil versi dari config tanpa fallback palsu |
| P2.14 | Preferensi `prefers-contrast` / `prefers-reduced-transparency` belum didukung | CSS | Tambahkan aturan kontras tinggi (border/teks) dan solid surface saat transparansi dikurangi |
| P2.15 | Pembersihan listener/observer | `resources/js/app.js` (listener resize/MutationObserver per tabset); chart tidak memantau perubahan `prefers-reduced-motion` runtime | Simpan referensi & cleanup; responsif terhadap perubahan preferensi saat runtime |
| P2.16 | Halaman masuk menampilkan ringkasan error di atas + inline | `auth/login.blade.php` | Fokuskan ringkasan saat submit gagal; hindari announcement ganda |
| P2.17 | Error console / runtime normal | Di browser tidak ada error console pada 10+ halaman yang dibuka (positif); realtime nonaktif belum diuji dengan WebSocket gagal | Tetap tambahkan UAT untuk realtime/polling gagal |

---

## 4. Pemetaan ke prinsip desain Apple

| Prinsip | Penilaian | Catatan |
|---|---|---|
| **Clarity** | Baik | Tipografi dan tabel tenang; tetapi rule key mentah, duplikasi pencarian, dan tabel dashboard yang terpotong mengurangi kejelasan |
| **Consistency** | Sedang | Token dan komponen konsisten; konfirmasi native vs inline, semantik toggle, brand mark belum seragam |
| **Feedback** | Lemah–sedang | Hover/fokus/reduced-motion baik; tidak ada pressed state, freshness, atau umpan balik kegagalan realtime |
| **Direct manipulation** | Sedang | Aksi cepat di tempat; drawer/gestur dan checklist token belum terasa langsung; target sentuh kecil |
| **Spatial consistency** | Sedang | Navigasi jelas, tetapi alerts memutus konteks daftar; aksi turun ke bawah pada 1024–1279 |
| **Restraint** | Kuat | Sesuai semangat ledger; rapikan bilah penggunaan di tabel dan kepadatan dashboard dua kolom |
| **Motion** | Baik | Durasi 120–200ms, reduced-motion dihormati; kelemahan pressed feedback dan chart re-fetch saat ganti tema |
| **Interruptibility** | Sedang | Drawer/menu belum bisa diinterupsi gestur; polling tidak mengganggu baca (baik) |
| **Accessibility** | Baik | Fondasi kuat; perbaiki semantik toggle, fokus error resolve, target sentuh, dan ukur kontras di browser |
| **Trust / responsibility** | Lemah | Status login palsu dan data basi tanpa indikasi adalah pelanggaran terbesar |

---

## 5. Rencana aksi prioritas

### Quick wins (1–2 hari)
1. Hapus/hubungkan status login palsu; tambahkan “last checked” nyata bila endpoint tersedia.
2. Tambahkan indikator `Diperbarui … WIB` + status koneksi + banner basi/retry dari `data-realtime-status` dan kegagalan refresh.
3. Perbaiki semantik toggle tema (nama tetap + `aria-pressed`) dan durasi copy 2 detik.
4. Tambahkan pressed state `:active`, `@media (hover: hover)`, serta 44px hit area untuk kontrol coarse.
5. Label ramah `AlertRule::label()` di detail alert + fokus otomatis ke textarea saat validasi Resolve gagal.
6. Samakan helper/`aria-describedby` form edit; sederhanakan CTA token reveal menjadi satu primary; tinggikan box token ke 56px.

### Medium (sekitar 1 minggu)
7. Master–detail alerts ≥1024px (492px), halaman penuh <1024, mempertahankan filter/posisi.
8. Pecah grafik `load-network`; update tema chart di tempat tanpa fetch ulang (target: 0 request series).
9. Perbaiki tabel: dashboard 1440 tanpa scroll horizontal; 9 kolom di ≥1280 tanpa Provider; 6 kolom tanpa scroll di 768–1023; putuskan nasib bilah penggunaan.
10. Satukan model pencarian topbar vs halaman; tampilkan topbar search sampai 768px.
11. Sidebar: hitungan server/alert, footer akun fungsional atau tanpa chevron, tooltip rail, keputusan Audit log.
12. Standarkan semua konfirmasi destruktif ke pola inline/modal bersama; konfirmasi rotate token.
13. Token reveal: checklist nyata/persist dan hubungkan ke waiting polling.
14. Alert settings scroll-spy; Activity metadata yang jelas; ringkasan lebih ringkas.

### Struktural (setelah UAT lanjutan)
15. Audit kontras terukur di kedua tema, uji keyboard traversal penuh, uji pembaca layar untuk live region & toggle, uji reduced-motion runtime.
16. Skeleton 300ms hanya pada panel yang terbukti lambat.
17. Gestur/interupsi drawer, pembersihan listener/observer, dukungan prefers-contrast/transparency.
18. QA visual otomatis (Playwright screenshot 4 breakpoint × 2 tema) untuk mencegah drift kontrak.

---

## 6. Matriks QA yang sudah vs belum dijalankan

### Sudah (sesi ini)
- Build aset (`npm run build`) dan aplikasi lokal Laravel berjalan; halaman login, dashboard, servers, detail server, alerts, detail alert, create wizard, token reveal, waiting, activity, settings, profile, security, users, deleted servers, agent guide, settings alerts dibuka di Chromium headless.
- Viewport 1440, 1024, 768 (terutama Servers + dashboard), 390 touch context (dashboard, servers, create, tokens, alert detail, login).
- Pengukuran: scrollWidth tabel, ukuran target sentuh, jumlah request `/series` saat toggle tema, grid alert detail, fokus validasi, tab scroll-spy, overflow body, jumlah live region copy/error console.
- Alur E2E: login → create server → review → token reveal → waiting.

### Belum
- Audit kontras terukur (rasio aktual) di terang/gelap.
- Keyboard traversal penuh + screen reader nyata; uji focus trap/restore via keyboard.
- `prefers-reduced-motion`, `prefers-contrast`, `prefers-reduced-transparency` runtime.
- Realtime WebSocket aktif/gagal dan polling gagal (simulasi jaringan) — realtime pada sesi ini nonaktif.
- Data ekstrem panjang (nama/token/hostname/angka), locale non-Latin, emoji.
- Screenshot semua halaman dalam mode gelap (baru dashboard & detail server).
- Konfirmasi dialogs, revoke/rotate token, purge deleted server, settings telegram flow.

---

## 7. Penutup

Reviu ini sekarang menggabungkan reviu statis dengan verifikasi aplikasi berjalan di Chromium pada data contoh. Skor tetap indikatif, tetapi temuan P0 dan P1 utama (status login palsu, tidak ada freshness UI, tabel dashboard terpotong di 1440, alerts bukan master–detail, rule key mentah, target sentuh, refetch chart saat ganti tema, dual-axis, CTA ganda token reveal) sudah terlihat langsung di browser. Perbaikan terbesar tetap satu tema: **jadikan konsol jujur tentang kondisi datanya sendiri**, lalu pertahankan disiplin visual yang sudah kuat.

---

## 8. Status implementasi — 2 Januari 2027

Perbaikan berikut sudah diimplementasikan dan diverifikasi ulang dengan test otomatis serta Playwright/Chromium pada aplikasi lokal:

- **Kejujuran status & login**: `SystemHealth` nyata memeriksa database + cache; footer login menampilkan status aktual, `Last check HH:MM:SS WIB`, versi, dan timezone; judul login 24px. Status tidak lagi di-hardcode “All systems operational”.
- **Freshness & kegagalan koneksi**: dashboard menampilkan `Data as of … WIB · refreshes every 30s`; footer tabel menampilkan `Updated … WIB`; strip metrik detail server memakai `data-live-value`; banner global `Connection lost — showing the last data received…` muncul saat request Livewire gagal dan hilang setelah request berikutnya sukses; status realtime gagal juga memicu banner.
- **Tabel & pencarian**: kolom Provider/Mail queue dan bar gauge dihapus; tabel memakai container query (`server-col-secondary`) sehingga 8 kolom tampil saat ruang cukup (dashboard 1440 tanpa scroll), kolom sekunder turun pada ruang sempit, dan 6 kolom di tablet tanpa scroll horizontal. Pencarian topbar (`md+`) dan filter mobile saling eksklusif — hanya satu input terlihat per viewport.
- **Chart**: `load-network` dual-axis dipecah menjadi chart `load` dan `network` satu sumbu; toggle tema hanya mewarnai ulang chart di tempat (`update('none')`) tanpa fetch ulang (terverifikasi request `/series` tetap 6 → 6).
- **Alert**: label rule ramah di header/timeline/State; validasi Resolve memindahkan fokus ke `#resolution_note`; clear token Telegram dan rotate token memakai konfirmasi inline (tanpa `wire:confirm`); tab anchor Alert settings melakukan scroll-spy dan memilih section terakhir saat mencapai dasar halaman.
- **Token reveal**: satu primary action (`Open server`), page-header bersama, kotak token 56px, checklist persisten per server+prefix token, langkah “Token copied” otomatis dari aksi copy, polling status first-sample tiap 5 detik via endpoint `GET /servers/{server}/status` (auth, minimal, `no-store`), dan tautan “Manage tokens” menuju halaman token.
- **Sidebar & interaksi**: hitungan server/alert (alert critical Berwarna crit) dari view composer; footer identitas menjadi tautan ke profil (bukan false affordance); tooltip rail kustom untuk nav; pressed state `:active`, hover hanya pada `@media (hover: hover)`, target 44px pada `pointer: coarse` (terukur tidak ada kontrol <44px di dashboard/server mobile); dukungan `prefers-contrast` dan `prefers-reduced-transparency`; helper `aria-describedby` field Placement di form edit.
- **Lain-lain**: feedback copy “Copied” 2 detik + timer reset; toggle tema memakai label tetap “Dark theme” + `aria-pressed`; `@media (prefers-reduced-motion)` tetap berlaku.

Verifikasi terakhir: PHPUnit 1235 test lulus, 39 test JS lulus, `npm run build` sukses, dan pemeriksaan browser pada 1440/1024/768/390 tidak menemukan overflow body maupun console error pada alur normal. Detail bukti perbaikan tercatat di plan `docs/superpowers/plans/2027-01-02-ui-ux-review-fixes.md`.

### Tindak lanjut tahap 2 (2 Januari 2027)

Item yang sebelumnya ditunda sudah diimplementasikan dan diverifikasi:

- **Alerts master–detail ≥1024px**: daftar master di kiri + pane detail 420px pada 1024–1279 dan 492px pada ≥1280; detail memakai komponen Livewire tersemat yang berbagi partial dengan halaman detail penuh. Memilih alert, filter, acknowledge/resolve, dan route detail <1024 sudah diperiksa di browser. `/alerts/{alert}` tetap tersedia.
- **Activity vs Audit log**: Activity di Fleet kini berupa feed 50 operasi terbaru tanpa filter; **Audit log** penuh dengan filter action/actor/tanggal berada di Admin (`/audit-log`). Metadata menampilkan `key=value` dengan redaksi token/secret/password dan pembatasan panjang nilai.
- **Gestur drawer mobile**: pointer drag-to-close 1:1 dengan threshold arah, velocity, snap-back, click suppression, dan pengembalian fokus. Diverifikasi via drag di viewport 390 (drawer tertutup, fokus kembali ke tombol Open navigation).
- **Skeleton 300ms & error chart**: skeleton chart muncul hanya bila pemuatan melewati 300ms dan hilang saat data siap; pesan error membedakan jaringan, HTTP 5xx, dan data tidak tersedia. Diverifikasi dengan respons `/series` diperlambat dan HTTP 500.
- **Login & Users**: ringkasan error login menerima fokus (email `autofocus` ditunda saat error); aksi baris Users menjadi tombol sekunder kompak dengan target coarse tetap 44px.

**Sisa QA yang belum dijalankan:** audit kontras terukur otomatis, uji pembaca layar nyata, dan QA manual perangkat fisik; secara fungsional item UI yang ditunda sudah ditangani.


### Tindak lanjut tahap 3 (2 Januari 2027)

- **Circular usage progress**: CPU, Memory, dan Disk di tabel fleet (Dashboard + Servers) dan kartu mobile kini memakai ring 40px dengan persen di tengah, warna ring memakai pita visual tetap: `--ok` di bawah 50%, `--warning` 50–79.99%, dan `--critical` ≥80% (tidak mengubah threshold Alert settings). Nilai kosong tetap `—` tanpa ring. `DESIGN.md` diperbarui dengan exception terbatas untuk komponen ini.
