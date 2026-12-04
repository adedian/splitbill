<?php
final class Http {
  static function input(): array {
    static $in = null; if ($in !== null) return $in;
    $ct = $_SERVER['CONTENT_TYPE'] ?? '';
    if (str_contains($ct, 'application/json')) $in = json_decode(file_get_contents('php://input') ?: '', true) ?: [];
    elseif (isset($_POST['data'])) $in = json_decode((string)$_POST['data'], true) ?: [];
    else $in = $_POST;
    return is_array($in) ? $in : [];
  }
  static function json(array $d, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
  }
  /** Simpan upload gambar tervalidasi; return nama file acak atau null. */
  static function image(string $field, string $kind, bool $allowPdf = false): ?string {
    $f = $_FILES[$field] ?? null;
    if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK) throw new ValidationError('Upload gagal', [$field => 'gagal']);
    if ($f['size'] > cfg('upload_max')) throw new ValidationError('Ukuran file maksimal 4 MB', [$field => 'terlalu besar']);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'] + ($allowPdf ? ['application/pdf' => 'pdf'] : []);
    if (!isset($ext[$mime])) throw new ValidationError('Format harus JPG/PNG/WEBP' . ($allowPdf ? '/PDF' : ''), [$field => 'format']);
    if ($mime !== 'application/pdf' && !@getimagesize($f['tmp_name'])) throw new ValidationError('File bukan gambar valid', [$field => 'format']);
    $dir = ROOT . "/storage/uploads/$kind"; @mkdir($dir, 0775, true);
    $name = bin2hex(random_bytes(16)) . '.' . $ext[$mime];
    if (!move_uploaded_file($f['tmp_name'], "$dir/$name") && !(PHP_SAPI === 'cli' && rename($f['tmp_name'], "$dir/$name"))) throw new HttpError(500, 'Gagal menyimpan file');
    return $name;
  }
}
