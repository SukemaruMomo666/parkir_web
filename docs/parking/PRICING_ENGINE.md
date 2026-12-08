# NusaPark — Parking Pricing Engine

Dokumen ini merinci logika perhitungan tarif parkir pada [`ParkingPricingEngine`](file:///c:/laragon/www/parkir_web/app/Services/Parking/ParkingPricingEngine.php).

## 1. Prinsip Snapshot Imutabel

* Saat kendaraan masuk, seluruh konfigurasi `ParkingRate` yang berlaku disalin ke `parking_sessions.rate_snapshot_json` bersama `timezone` lokasi.
* **Perubahan tarif di `parking_rates` setelah kendaraan masuk tidak akan pernah memengaruhi sesi yang sedang berjalan.**
* Baik endpoint estimasi (`/estimate`), kalkulasi (`/calculate`), maupun penyelesaian keluar (`/exit`) membaca **secara eksklusif** dari `rate_snapshot_json`.

## 2. Prioritas Pemilihan Tarif

[`ParkingPricingEngine::selectApplicableRate()`](file:///c:/laragon/www/parkir_web/app/Services/Parking/ParkingPricingEngine.php) memilih tarif aktif dengan urutan skor:

1. Tarif khusus `parking_area_id` yang cocok dengan kategori kendaraan (`vehicle_type`), hari operasional (`applicable_days` dalam timezone lokasi), dan rentang waktu (`effective_from`–`effective_until`).
2. Tarif level lokasi (`parking_area_id = null`) dengan kecocokan yang sama.

## 3. Model Tarif & Aturan Perhitungan

1. **Grace Period (`grace_period_minutes`)**:
   * Jika `duration_minutes <= grace_period_minutes`, maka `calculated_fee = 0` dan `within_grace_period = true`.
2. **Pembulatan Jam (`ceil`)**:
   * Setiap menit lebih di atas batas durasi dasar atau batas jam dibulatkan ke atas (`ceil(minutes / 60)`). Contoh: 75 menit dengan `base_duration_minutes = 60` dihitung 2 jam.
3. **Model `flat`**:
   * Mengenakan `base_fee` satu kali per kunjungan (atau per hari jika `rules_json.flat_per_day = true`).
4. **Model `hourly`**:
   * Blok awal `base_duration_minutes` mengenakan `base_fee`, setiap jam berikutnya mengenakan `hourly_fee` (atau `hourly_fee * jam` jika `base_fee = 0`).
   * Dibatasi oleh `daily_max_fee` per hari kalender bila bernilai > 0.
5. **Model `progressive`**:
   * Jam pertama mengenakan `base_fee`, jam berikutnya memakai `rules_json.tiers` (berdasarkan `from_hour` & `rate`) atau `hourly_fee` + `progressive_step`, dibatasi `daily_max_fee` per hari kalender.
6. **Model `daily`**:
   * Mengenakan `daily_max_fee ?: base_fee` dikalikan jumlah hari kalender yang dilintasi.

## 4. Lintas Hari & Zona Waktu Lokasi

* Seluruh kalkulasi mengonversi `entered_at` dan `referenceTime` dari UTC ke timezone lokasi (default `Asia/Jakarta`).
* [`splitByCalendarDay()`](file:///c:/laragon/www/parkir_web/app/Services/Parking/ParkingPricingEngine.php) memecah durasi pada batas tengah malam (`00:00`) lokal sehingga parkir lintas hari menghitung cap harian (`daily_max_fee`) secara adil per hari kalender.

## 5. Estimasi vs Tagihan Final

* **Estimasi (`estimate()`)**: Mengembalikan `is_final: false` dan `estimated_fee` tanpa mengubah kolom `calculated_fee`/`total_fee` di database.
* **Tagihan Final (`calculateFinal()`)**: Dipanggil saat konfirmasi hitung tarif, inisiasi pembayaran backend, dan otorisasi keluar (`is_final: true`). Nilai resmi disimpan di `total_fee`.
