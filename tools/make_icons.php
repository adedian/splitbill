<?php
// Buat ikon PWA (GD): php tools/make_icons.php
$out = __DIR__ . '/../public/assets/icons'; @mkdir($out, 0775, true);
function icon(int $s, bool $maskable): GdImage {
  $im = imagecreatetruecolor($s, $s); imagealphablending($im, true); imagesavealpha($im, true);
  $bg = imagecolorallocate($im, 74, 65, 112); $peach = imagecolorallocate($im, 242, 197, 140); $ink = imagecolorallocate($im, 58, 47, 85); $dark = imagecolorallocate($im, 60, 51, 88);
  imagefill($im, 0, 0, $bg);
  $k = $maskable ? 0.52 : 0.62; $w = (int)($s * $k); $h = (int)($w * 1.12); $x = (int)(($s - $w) / 2); $y = (int)(($s - $h) / 2);
  imagefilledrectangle($im, $x + 12, $y, $x + $w - 12, $y + $h, $peach); imagefilledrectangle($im, $x, $y + 12, $x + $w, $y + $h - 12, $peach);
  foreach ([[$x + 12, $y + 12], [$x + $w - 12, $y + 12], [$x + 12, $y + $h - 12], [$x + $w - 12, $y + $h - 12]] as [$cx, $cy]) imagefilledellipse($im, $cx, $cy, 24, 24, $peach);
  $ny = $y + (int)($h * 0.3); imagefilledellipse($im, $x, $ny, (int)($s * .07), (int)($s * .07), $bg); imagefilledellipse($im, $x + $w, $ny, (int)($s * .07), (int)($s * .07), $bg);
  imagesetthickness($im, max(3, (int)($s / 64)));
  for ($i = 0; $i < 16; $i++) if ($i % 2 == 0) imageline($im, $x + 14 + (int)($i * ($w - 28) / 16), $ny, $x + 14 + (int)(($i + 1) * ($w - 28) / 16), $ny, $ink);
  $bx = (int)($s / 2); $by = $y + (int)($h * 0.62); $r = (int)($w * .2);
  imagefilledellipse($im, $bx - $r, $by, $r * 2, $r * 2, $dark); imagefilledellipse($im, $bx + $r, $by, $r * 2, $r * 2, $ink);
  return $im;
}
foreach ([['icon-192', 192, false], ['icon-512', 512, false], ['maskable-512', 512, true], ['apple-180', 180, false]] as [$n, $s, $m]) { imagepng(icon($s, $m), "$out/$n.png"); echo "$n.png\n"; }
file_put_contents("$out/favicon.svg", '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="14" fill="#4A4170"/><path d="M18 12h28v40l-7-4-7 4-7-4-7 4z" fill="#F2C58C"/><path d="M24 24h16M24 32h16" stroke="#3A2F55" stroke-width="3" stroke-linecap="round"/></svg>');
