# NusaPark License Plate Normalization Specification

Layanan `App\Services\Anpr\PlateNormalizationService` memproses string hasil OCR tanpa memodifikasi karakter secara agresif atau menghilangkan teks asli.

## 1. Aturan Normalisasi

1. **Pelestarian Hasil Asli**: Kolom `raw_plate` pada `anpr_recognitions` selalu menyimpan bacaan asli engine dan bersifat permanen.
2. **Spasi & Kapitalisasi**: Spasi berlebih dihapus, karakter diseragamkan ke huruf kapital, dan untuk pola pelat bersih `[A-Z0-9\s\-]` pada wilayah Indonesia (`ID`), diformat konsisten (`"  b1234xyz "` -> `"B 1234 XYZ"`).
3. **Kunci Pencarian (`plate_key`)**: Versi alfanumerik tanpa spasi (`"B1234XYZ"`) untuk pencocokan terhadap `vehicles.plate_normalized`.
4. **Larangan Mutasi OCR Sembarangan**: Karakter ambigu atau simbol noise (`"B?99#X"`) tidak diubah otomatis; tanda baca tetap dipertahankan sehingga `pattern_valid` bernilai `false` dan diteruskan ke antrean pemeriksaan manual.

## 2. Validasi Pola Wilayah

Pola default pada `config/anpr.php`:
- `ID`: `/^[A-Z]{1,2}\s?[0-9]{1,4}(\s?[A-Z]{1,3})?$/`
- `GENERIC`: `/^[A-Z0-9\s\-]{3,16}$/`
