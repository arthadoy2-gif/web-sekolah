<?php
// Import data siswa dari file .xlsx atau .csv.
// Dipakai data_siswa.php untuk memproses unggahan dan template_import_siswa.php untuk
// membuat template. Pembacaan xlsx tidak memakai ekstensi zip, cukup zlib yang aktif di XAMPP.

const IMPORT_SISWA_MAKS_BARIS = 2000;
const IMPORT_SISWA_MAKS_BYTE = 3145728;
const IMPORT_SISWA_MAKS_ISI = 20971520;
const IMPORT_SISWA_MAKS_TOTAL_ISI = 41943040;

function import_siswa_bersih($nilai): string
{
    $teks = (string)$nilai;
    $teks = str_replace("\xC2\xA0", ' ', $teks);
    $teks = trim($teks);
    if (preg_match('/^\d+\.0+$/', $teks)) {
        $teks = preg_replace('/\.0+$/', '', $teks);
    }
    return $teks;
}

function import_siswa_normal($nilai): string
{
    $teks = import_siswa_bersih($nilai);
    $teks = preg_replace('/\s+/u', ' ', $teks);
    return mb_strtolower($teks, 'UTF-8');
}

function import_siswa_kolom_index(string $ref): ?int
{
    if (!preg_match('/^([A-Za-z]+)(\d+)$/', trim($ref), $cocok)) {
        return null;
    }
    $huruf = strtoupper($cocok[1]);
    $index = 0;
    for ($i = 0; $i < strlen($huruf); $i++) {
        $index = ($index * 26) + (ord($huruf[$i]) - 64);
    }
    return $index - 1;
}

function import_siswa_peta_header(string $judul): ?string
{
    $kunci = preg_replace('/[^a-z0-9]/', '', strtolower($judul));
    if ($kunci === '') {
        return null;
    }
    $peta = [
        'nis' => 'nis',
        'nisn' => 'nisn',
        'nama' => 'nama',
        'namasiswa' => 'nama',
        'namalengkap' => 'nama',
        'jeniskelamin' => 'jk',
        'jeniskelaminlp' => 'jk',
        'jk' => 'jk',
        'gender' => 'jk',
        'lp' => 'jk',
        'kelas' => 'kelas',
        'namakelas' => 'kelas',
        'alamat' => 'alamat',
        'nohp' => 'no_hp',
        'nomorhp' => 'no_hp',
        'hp' => 'no_hp',
        'telepon' => 'no_hp',
        'notelp' => 'no_hp',
        'whatsapp' => 'no_hp',
        'nowa' => 'no_hp',
        'status' => 'status',
        'statusiswa' => 'status',
    ];
    if (isset($peta[$kunci])) {
        return $peta[$kunci];
    }
    if (strpos($kunci, 'nisn') !== false) {
        return 'nisn';
    }
    if (strpos($kunci, 'nis') !== false) {
        return 'nis';
    }
    if (strpos($kunci, 'namasiswa') !== false || strpos($kunci, 'namalengkap') !== false) {
        return 'nama';
    }
    if (strpos($kunci, 'jeniskelamin') !== false) {
        return 'jk';
    }
    if (strpos($kunci, 'kelas') !== false) {
        return 'kelas';
    }
    if (strpos($kunci, 'alamat') !== false) {
        return 'alamat';
    }
    if (strpos($kunci, 'hp') !== false || strpos($kunci, 'telepon') !== false || strpos($kunci, 'whatsapp') !== false || strpos($kunci, 'wa') !== false) {
        return 'no_hp';
    }
    if (strpos($kunci, 'status') !== false) {
        return 'status';
    }
    return null;
}

function import_siswa_unzip(string $bin): array
{
    $posEocd = strrpos($bin, "PK\x05\x06");
    if ($posEocd === false) {
        throw new RuntimeException('File .xlsx tidak dikenali. Pastikan file benar-benar berformat Excel (.xlsx).');
    }
    $eocd = unpack('vdisk/vcddisk/ventries/vtotal/Vcdsize/Vcdoffset/vkomentar', substr($bin, $posEocd + 4, 18));
    if ($eocd['total'] < 1 || $eocd['total'] === 0xFFFF || $eocd['cdoffset'] === 0xFFFFFFFF) {
        throw new RuntimeException('Struktur file Excel tidak didukung. Simpan ulang sebagai .xlsx lalu coba lagi.');
    }

    $pos = (int)$eocd['cdoffset'];
    if ($pos < 0 || $pos >= strlen($bin)) {
        throw new RuntimeException('File Excel rusak atau tidak lengkap.');
    }
    $berkas = [];
    $totalIsi = 0;
    for ($i = 0; $i < $eocd['total']; $i++) {
        if ($pos + 46 > strlen($bin) || substr($bin, $pos, 4) !== "PK\x01\x02") {
            throw new RuntimeException('File Excel rusak atau tidak lengkap.');
        }
        $kepala = unpack('vversion/vneeded/vflags/vmethod/vtime/vdate/Vcrc/Vcomp/Vuncomp/vnlen/velen/vclen/vdisk/vint/Vext/Voff', substr($bin, $pos + 4, 42));
        if (!is_array($kepala)) {
            throw new RuntimeException('File Excel rusak atau tidak lengkap.');
        }
        $nama = str_replace('\\', '/', substr($bin, $pos + 46, $kepala['nlen']));
        $pos += 46 + $kepala['nlen'] + $kepala['elen'] + $kepala['clen'];
        if ($nama === '') {
            continue;
        }

        $perlu = in_array($nama, ['xl/workbook.xml', 'xl/_rels/workbook.xml.rels', 'xl/sharedStrings.xml'], true)
            || preg_match('#^xl/worksheets/sheet\d+\.xml$#', $nama);
        if (!$perlu) {
            continue;
        }
        if ((int)$kepala['flags'] & 0x1) {
            throw new RuntimeException('File Excel dilindungi kata sandi. Buka proteksinya lalu simpan ulang.');
        }
        if ((int)$kepala['uncomp'] > IMPORT_SISWA_MAKS_ISI) {
            throw new RuntimeException('Isi file Excel terlalu besar. Pecah file menjadi beberapa bagian.');
        }

        $awalLokal = (int)$kepala['off'];
        if ($awalLokal + 30 > strlen($bin) || substr($bin, $awalLokal, 4) !== "PK\x03\x04") {
            throw new RuntimeException('File Excel rusak pada bagian isi.');
        }
        $lokal = unpack('vnlen/velen', substr($bin, $awalLokal + 26, 4));
        $awalIsi = $awalLokal + 30 + $lokal['nlen'] + $lokal['elen'];
        $comp = (int)$kepala['comp'];
        if ($comp < 0 || $awalIsi + $comp > strlen($bin)) {
            throw new RuntimeException('File Excel rusak pada bagian isi.');
        }
        $mentah = substr($bin, $awalIsi, $comp);

        if ((int)$kepala['method'] === 0) {
            $isi = $mentah;
        } elseif ((int)$kepala['method'] === 8) {
            $isi = gzinflate($mentah, IMPORT_SISWA_MAKS_ISI + 1);
            if ($isi === false) {
                throw new RuntimeException('Isi file Excel gagal dibaca.');
            }
        } else {
            throw new RuntimeException('Metode kompresi file Excel tidak didukung.');
        }
        if (strlen($isi) > IMPORT_SISWA_MAKS_ISI) {
            throw new RuntimeException('Isi file Excel terlalu besar. Pecah file menjadi beberapa bagian.');
        }
        $totalIsi += strlen($isi);
        if ($totalIsi > IMPORT_SISWA_MAKS_TOTAL_ISI) {
            throw new RuntimeException('Isi file Excel terlalu besar. Pecah file menjadi beberapa bagian.');
        }
        $berkas[$nama] = $isi;
    }
    return $berkas;
}

function import_siswa_zip(array $berkas): string
{
    $isi = '';
    $pusat = '';
    foreach ($berkas as $nama => $data) {
        $crc = crc32($data);
        $padat = gzdeflate($data, 9);
        if ($padat === false || strlen($padat) >= strlen($data)) {
            $metode = 0;
            $payload = $data;
        } else {
            $metode = 8;
            $payload = $padat;
        }
        $offset = strlen($isi);
        $isi .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, $metode, 0, 0, $crc, strlen($payload), strlen($data), strlen($nama), 0) . $nama . $payload;
        $pusat .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, $metode, 0, 0, $crc, strlen($payload), strlen($data), strlen($nama), 0, 0, 0, 0, 0, $offset) . $nama;
    }
    $awalPusat = strlen($isi);
    $isi .= $pusat;
    $isi .= pack('VvvvvVVv', 0x06054b50, 0, 0, count($berkas), count($berkas), strlen($pusat), $awalPusat, 0);
    return $isi;
}

function import_siswa_lembar_pertama(array $berkas): string
{
    $nsUtama = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $nsRel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    if (isset($berkas['xl/workbook.xml'], $berkas['xl/_rels/workbook.xml.rels'])) {
        $workbook = @simplexml_load_string($berkas['xl/workbook.xml'], 'SimpleXMLElement', LIBXML_NONET);
        $rels = @simplexml_load_string($berkas['xl/_rels/workbook.xml.rels'], 'SimpleXMLElement', LIBXML_NONET);
        if ($workbook !== false && $rels !== false) {
            $lembar = $workbook->children($nsUtama)->sheets->sheet[0] ?? null;
            if ($lembar) {
                $rid = (string)$lembar->attributes($nsRel)->id;
                foreach ($rels->children('http://schemas.openxmlformats.org/package/2006/relationships')->Relationship as $rel) {
                    if ((string)$rel->attributes()->Id !== $rid) {
                        continue;
                    }
                    $target = ltrim((string)$rel->attributes()->Target, '/');
                    if (strpos($target, 'xl/') !== 0) {
                        $target = 'xl/' . $target;
                    }
                    if (isset($berkas[$target])) {
                        return $target;
                    }
                }
            }
        }
    }
    foreach (array_keys($berkas) as $nama) {
        if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $nama)) {
            return $nama;
        }
    }
    throw new RuntimeException('Lembar kerja Excel tidak ditemukan di dalam file.');
}

function import_siswa_baca_xlsx(string $bin): array
{
    $berkas = import_siswa_unzip($bin);
    $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    $teksBersama = [];
    if (isset($berkas['xl/sharedStrings.xml'])) {
        $shared = @simplexml_load_string($berkas['xl/sharedStrings.xml'], 'SimpleXMLElement', LIBXML_NONET);
        if ($shared !== false) {
            foreach ($shared->children($ns)->si as $si) {
                $teks = '';
                foreach ($si->xpath('.//*[local-name()="t"]') ?: [] as $t) {
                    $teks .= (string)$t;
                }
                $teksBersama[] = $teks;
            }
        }
    }

    $lembar = import_siswa_lembar_pertama($berkas);
    $sheet = @simplexml_load_string($berkas[$lembar], 'SimpleXMLElement', LIBXML_NONET);
    if ($sheet === false) {
        throw new RuntimeException('Lembar kerja Excel gagal dibaca.');
    }

    $hasil = [];
    $sheetData = $sheet->children($ns)->sheetData;
    if (!$sheetData) {
        return $hasil;
    }
    foreach ($sheetData->children($ns)->row as $row) {
        $nomor = (int)$row->attributes()->r;
        $sel = [];
        $maks = -1;
        foreach ($row->children($ns)->c as $c) {
            $index = import_siswa_kolom_index((string)$c->attributes()->r);
            if ($index === null) {
                continue;
            }
            $tipe = (string)$c->attributes()->t;
            if ($tipe === 's') {
                $kunci = (int)$c->children($ns)->v;
                $nilai = $teksBersama[$kunci] ?? '';
            } elseif ($tipe === 'inlineStr') {
                $nilai = '';
                foreach ($c->xpath('.//*[local-name()="t"]') ?: [] as $t) {
                    $nilai .= (string)$t;
                }
            } else {
                $nilai = (string)$c->children($ns)->v;
            }
            $sel[$index] = $nilai;
            if ($index > $maks) {
                $maks = $index;
            }
        }
        $baris = [];
        for ($i = 0; $i <= $maks; $i++) {
            $baris[] = $sel[$i] ?? '';
        }
        $hasil[] = ['baris' => $nomor > 0 ? $nomor : count($hasil) + 1, 'nilai' => $baris];
        if (count($hasil) > IMPORT_SISWA_MAKS_BARIS + 200) {
            throw new RuntimeException('Jumlah baris melebihi batas ' . IMPORT_SISWA_MAKS_BARIS . ' baris per file. Pecah file menjadi beberapa bagian.');
        }
    }
    return $hasil;
}

function import_siswa_baca_csv(string $path): array
{
    $isi = file_get_contents($path);
    if ($isi === false) {
        throw new RuntimeException('File CSV gagal dibaca.');
    }
    if (substr($isi, 0, 3) === "\xEF\xBB\xBF") {
        $isi = substr($isi, 3);
    }
    if (!mb_check_encoding($isi, 'UTF-8')) {
        $isi = mb_convert_encoding($isi, 'UTF-8', 'Windows-1252');
    }

    $barisPertama = strtok($isi, "\r\n");
    $pemisah = ',';
    $terbanyak = 0;
    foreach ([',', ';', "\t"] as $kandidat) {
        $jumlah = substr_count((string)$barisPertama, $kandidat);
        if ($jumlah > $terbanyak) {
            $terbanyak = $jumlah;
            $pemisah = $kandidat;
        }
    }

    $pegangan = fopen('php://temp', 'r+');
    fwrite($pegangan, $isi);
    rewind($pegangan);

    $hasil = [];
    $nomor = 0;
    while (($kolom = fgetcsv($pegangan, 0, $pemisah, '"', '\\')) !== false) {
        $nomor++;
        if ($kolom === [null]) {
            continue;
        }
        $hasil[] = [
            'baris' => $nomor,
            'nilai' => array_map(static function ($v) {
                return $v === null ? '' : (string)$v;
            }, $kolom),
        ];
        if (count($hasil) > IMPORT_SISWA_MAKS_BARIS + 200) {
            fclose($pegangan);
            throw new RuntimeException('Jumlah baris melebihi batas ' . IMPORT_SISWA_MAKS_BARIS . ' baris per file. Pecah file menjadi beberapa bagian.');
        }
    }
    fclose($pegangan);
    return $hasil;
}

function import_siswa_dari_upload(mysqli $conn, array $file): array
{
    if (!isset($file['error']) || is_array($file['error'])) {
        throw new RuntimeException('Berkas tidak terunggah dengan benar.');
    }
    if ((int)$file['error'] !== UPLOAD_ERR_OK) {
        $pesan = [
            UPLOAD_ERR_INI_SIZE => 'Ukuran file melebihi batas server.',
            UPLOAD_ERR_FORM_SIZE => 'Ukuran file terlalu besar.',
            UPLOAD_ERR_PARTIAL => 'File hanya terunggah sebagian. Coba lagi.',
            UPLOAD_ERR_NO_FILE => 'Pilih file yang akan diimpor.',
            UPLOAD_ERR_NO_TMP_DIR => 'Folder sementara server tidak tersedia.',
            UPLOAD_ERR_CANT_WRITE => 'File gagal disimpan di server.',
            UPLOAD_ERR_EXTENSION => 'Unggahan dihentikan oleh server.',
        ];
        throw new RuntimeException($pesan[(int)$file['error']] ?? 'File gagal diunggah.');
    }
    if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Berkas unggahan tidak valid.');
    }
    if ((int)$file['size'] <= 0 || (int)$file['size'] > IMPORT_SISWA_MAKS_BYTE) {
        throw new RuntimeException('Ukuran file maksimal 3 MB.');
    }

    $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['xlsx', 'csv'], true)) {
        throw new RuntimeException('Format file harus .xlsx atau .csv.');
    }

    if ($ext === 'xlsx') {
        $bin = file_get_contents($file['tmp_name']);
        if ($bin === false || strncmp($bin, "PK\x03\x04", 4) !== 0) {
            throw new RuntimeException('File bukan .xlsx yang valid. Simpan ulang file dari Excel lalu unggah kembali.');
        }
        $rows = import_siswa_baca_xlsx($bin);
    } else {
        $rows = import_siswa_baca_csv($file['tmp_name']);
    }

    return import_siswa_proses($conn, $rows);
}

function import_siswa_proses(mysqli $conn, array $rows): array
{
    $posHeader = null;
    $kolom = [];
    foreach ($rows as $pos => $row) {
        $kandidat = [];
        foreach ($row['nilai'] as $index => $sel) {
            $field = import_siswa_peta_header((string)$sel);
            if ($field !== null && !isset($kandidat[$field])) {
                $kandidat[$field] = (int)$index;
            }
        }
        if (isset($kandidat['nis'], $kandidat['nama'])) {
            $posHeader = $pos;
            $kolom = $kandidat;
            break;
        }
    }

    if ($posHeader === null) {
        throw new RuntimeException('Baris judul tidak ditemukan. Gunakan template import agar kolom NIS, NISN, Nama, Jenis Kelamin, dan Kelas terbaca.');
    }

    $kurang = [];
    foreach (['nis' => 'NIS', 'nisn' => 'NISN', 'nama' => 'Nama', 'jk' => 'Jenis Kelamin', 'kelas' => 'Kelas'] as $field => $label) {
        if (!isset($kolom[$field])) {
            $kurang[] = $label;
        }
    }
    if ($kurang) {
        throw new RuntimeException('Kolom berikut tidak ditemukan: ' . implode(', ', $kurang) . '. Gunakan template yang disediakan.');
    }

    $data = array_slice($rows, $posHeader + 1);
    if (!$data) {
        throw new RuntimeException('File hanya berisi judul kolom. Tambahkan data siswa terlebih dahulu.');
    }
    if (count($data) > IMPORT_SISWA_MAKS_BARIS) {
        throw new RuntimeException('Jumlah baris melebihi batas ' . IMPORT_SISWA_MAKS_BARIS . ' baris per file. Pecah file menjadi beberapa bagian.');
    }

    $kelasMap = [];
    $hasilKelas = mysqli_query($conn, "SELECT id, nama_kelas FROM kelas");
    if ($hasilKelas) {
        while ($kelas = mysqli_fetch_assoc($hasilKelas)) {
            $kelasMap[import_siswa_normal($kelas['nama_kelas'])] = (int)$kelas['id'];
        }
    }
    if (!$kelasMap) {
        throw new RuntimeException('Belum ada data kelas. Tambahkan kelas di menu Kelola Kelas sebelum mengimpor siswa.');
    }

    $stmtCek = mysqli_prepare($conn, "SELECT id FROM siswa WHERE nis = ? OR nisn = ? LIMIT 1");
    $stmtSiswa = mysqli_prepare($conn, "INSERT INTO siswa (nis, nisn, nama, jenis_kelamin, kelas_id, alamat, no_hp, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmtAkun = mysqli_prepare($conn, "INSERT IGNORE INTO users (nama, NISN, password, role) VALUES (?, ?, '123456', 'siswa')");
    $stmtKontak = mysqli_prepare($conn, "UPDATE users SET no_hp = ?, alamat = ? WHERE NISN = ?");
    if (!$stmtCek || !$stmtSiswa || !$stmtAkun || !$stmtKontak) {
        throw new RuntimeException('Gagal menyiapkan proses import di database.');
    }

    $masuk = 0;
    $dilewati = [];
    $sudahNis = [];
    $sudahNisn = [];
    $petaJk = [
        'L' => 'L', 'LAKI-LAKI' => 'L', 'LAKI LAKI' => 'L', 'PRIA' => 'L', 'MALE' => 'L',
        'P' => 'P', 'PEREMPUAN' => 'P', 'WANITA' => 'P', 'FEMALE' => 'P',
    ];

    mysqli_begin_transaction($conn);
    try {
        foreach ($data as $row) {
            $sel = $row['nilai'];
            $ambil = static function (string $field) use ($kolom, $sel): string {
                if (!isset($kolom[$field])) {
                    return '';
                }
                return import_siswa_bersih($sel[$kolom[$field]] ?? '');
            };

            $nis = $ambil('nis');
            $nisn = $ambil('nisn');
            $nama = preg_replace('/\s+/u', ' ', $ambil('nama'));
            $jkRaw = $ambil('jk');
            $kelasRaw = $ambil('kelas');
            $alamat = $ambil('alamat');
            $noHp = $ambil('no_hp');
            $statusRaw = mb_strtolower($ambil('status'), 'UTF-8');

            if ($nis === '' && $nisn === '' && $nama === '' && $kelasRaw === '') {
                continue;
            }

            $alasan = null;
            $jk = strtoupper(preg_replace('/\s+/u', ' ', $jkRaw));
            $status = $statusRaw === '' ? 'aktif' : $statusRaw;
            $kelasKunci = import_siswa_normal($kelasRaw);
            $kelasId = $kelasMap[$kelasKunci] ?? null;

            if ($nis === '') {
                $alasan = 'NIS kosong.';
            } elseif (mb_strlen($nis) > 30) {
                $alasan = 'NIS lebih dari 30 karakter.';
            } elseif ($nisn === '') {
                $alasan = 'NISN kosong.';
            } elseif (mb_strlen($nisn) > 30) {
                $alasan = 'NISN lebih dari 30 karakter.';
            } elseif ($nama === '') {
                $alasan = 'Nama kosong.';
            } elseif (mb_strlen($nama) > 100) {
                $alasan = 'Nama lebih dari 100 karakter.';
            } elseif (!isset($petaJk[$jk])) {
                $alasan = 'Jenis kelamin harus L atau P.';
            } elseif ($kelasRaw === '' || $kelasId === null) {
                $alasan = 'Kelas "' . $kelasRaw . '" tidak ditemukan di Kelola Kelas.';
            } elseif (mb_strlen($noHp) > 20) {
                $alasan = 'No HP lebih dari 20 karakter.';
            } elseif (!in_array($status, ['aktif', 'nonaktif', 'lulus'], true)) {
                $alasan = 'Status harus aktif, nonaktif, atau lulus.';
            } elseif (isset($sudahNis[$nis])) {
                $alasan = 'NIS sudah ada di file ini.';
            } elseif (isset($sudahNisn[$nisn])) {
                $alasan = 'NISN sudah ada di file ini.';
            }

            if ($alasan === null) {
                mysqli_stmt_bind_param($stmtCek, 'ss', $nis, $nisn);
                mysqli_stmt_execute($stmtCek);
                mysqli_stmt_store_result($stmtCek);
                if (mysqli_stmt_num_rows($stmtCek) > 0) {
                    $alasan = 'NIS atau NISN sudah terdaftar di data siswa.';
                }
                mysqli_stmt_free_result($stmtCek);
            }

            if ($alasan !== null) {
                $dilewati[] = ['baris' => (int)$row['baris'], 'alasan' => $alasan];
                continue;
            }

            $jkFinal = $petaJk[$jk];
            mysqli_stmt_bind_param($stmtSiswa, 'ssssisss', $nis, $nisn, $nama, $jkFinal, $kelasId, $alamat, $noHp, $status);
            try {
                mysqli_stmt_execute($stmtSiswa);
                mysqli_stmt_bind_param($stmtAkun, 'ss', $nama, $nisn);
                mysqli_stmt_execute($stmtAkun);
                mysqli_stmt_bind_param($stmtKontak, 'sss', $noHp, $alamat, $nisn);
                mysqli_stmt_execute($stmtKontak);
                $masuk++;
                $sudahNis[$nis] = true;
                $sudahNisn[$nisn] = true;
            } catch (mysqli_sql_exception $ex) {
                if ((int)$ex->getCode() !== 1062) {
                    throw $ex;
                }
                $dilewati[] = [
                    'baris' => (int)$row['baris'],
                    'alasan' => 'NIS atau NISN sudah terdaftar di data siswa.',
                ];
            }
        }
        mysqli_commit($conn);
    } catch (Throwable $ex) {
        mysqli_rollback($conn);
        throw $ex;
    } finally {
        mysqli_stmt_close($stmtCek);
        mysqli_stmt_close($stmtSiswa);
        mysqli_stmt_close($stmtAkun);
        mysqli_stmt_close($stmtKontak);
    }

    return [
        'masuk' => $masuk,
        'total' => $masuk + count($dilewati),
        'dilewati' => $dilewati,
    ];
}

function import_siswa_template_xlsx(): string
{
    $judul = ['NIS', 'NISN', 'Nama', 'Jenis Kelamin', 'Kelas', 'Alamat', 'No HP', 'Status'];
    $huruf = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];
    $lebar = [14, 16, 28, 15, 22, 32, 18, 12];

    $sel = '';
    foreach ($judul as $i => $teks) {
        $sel .= '<c r="' . $huruf[$i] . '1" s="1" t="inlineStr"><is><t>'
            . htmlspecialchars($teks, ENT_XML1 | ENT_QUOTES, 'UTF-8')
            . '</t></is></c>';
    }
    $kolomXml = '';
    foreach ($lebar as $i => $w) {
        $kolomXml .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $w . '" customWidth="1"/>';
    }

    $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="' . $ns . '">'
        . '<dimension ref="A1:H1"/>'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="15"/>'
        . '<cols>' . $kolomXml . '</cols>'
        . '<sheetData><row r="1" ht="22" customHeight="1">' . $sel . '</row></sheetData>'
        . '<autoFilter ref="A1:H1"/>'
        . '<dataValidations count="2">'
        . '<dataValidation type="list" allowBlank="1" showErrorMessage="1" sqref="D2:D2001"><formula1>"L,P"</formula1></dataValidation>'
        . '<dataValidation type="list" allowBlank="1" showErrorMessage="1" sqref="H2:H2001"><formula1>"aktif,nonaktif,lulus"</formula1></dataValidation>'
        . '</dataValidations>'
        . '<pageMargins left="0.7" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3"/>'
        . '</worksheet>';

    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="' . $ns . '">'
        . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
        . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
        . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>';

    $berkas = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="' . $ns . '" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<bookViews><workbookView/></bookViews>'
            . '<sheets><sheet name="Data Siswa" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>',
        'xl/styles.xml' => $styles,
        'xl/worksheets/sheet1.xml' => $sheet,
    ];

    return import_siswa_zip($berkas);
}
