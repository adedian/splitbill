<?php
/** Aritmetika uang berbasis BCMath (string desimal). */
final class Money {
  /** Validasi angka & normalisasi ke string dengan $scale desimal (dipotong). */
  static function num($v, string $field, int $scale = 2, bool $allowNull = false, bool $allowNeg = false): ?string {
    if ($v === null || $v === '') { if ($allowNull) return null; throw new ValidationError("$field wajib diisi", [$field => 'wajib']); }
    $s = is_string($v) ? trim($v) : (is_int($v) ? (string)$v : (is_float($v) ? rtrim(rtrim(sprintf('%.8F', $v), '0'), '.') : ''));
    $re = $allowNeg ? '/^-?\d{1,15}(\.\d{1,8})?$/' : '/^\d{1,15}(\.\d{1,8})?$/';
    if (!preg_match($re, $s)) throw new ValidationError("$field tidak valid", [$field => 'tidak valid']);
    return bcadd($s, '0', $scale);
  }
  /** Pembulatan ke Rupiah (half away from zero) → string integer. */
  static function round0(string $s): string {
    $neg = bccomp($s, '0', 8) < 0;
    $a = $neg ? bcmul($s, '-1', 8) : $s;
    $i = explode('.', bcadd($a, '0.5', 8))[0];
    return ($neg && $i !== '0') ? '-' . $i : $i;
  }
  static function r(string $s): int { return (int)self::round0($s); }
}
