// Animasi login: si gendut lahap makan risol (SVG + SMIL, tanpa gambar eksternal).
// Siklus 8 dtk: 4 gigitan. Gigitan kena mulut pada 0.10 / 0.35 / 0.60 / 0.85 dari siklus.
const L = '192 120', M = '151 76';
const T = '0;.1;.17;.28;.35;.42;.53;.6;.67;.78;.85;.92;1';
const seq = (a, b) => [a, b, a, a, b, a, a, b, a, a, b, a, a];
const crumb = (t) => `<g opacity="0">
  <circle cx="128" cy="79" r="1.7" fill="#E3A042"/><circle cx="137" cy="81" r="1.4" fill="#F0C16E"/><circle cx="132" cy="84" r="1.2" fill="#E3A042"/>
  <animate attributeName="opacity" begin="${t}s" dur="8s" repeatCount="indefinite" keyTimes="0;.02;.08;1" values="0;1;0;0"/>
  <animateTransform attributeName="transform" type="translate" begin="${t}s" dur="8s" repeatCount="indefinite" keyTimes="0;.02;.08;1" values="0 0;0 2;0 14;0 14"/>
</g>`;
const bite = (cx, cy, r, k) => `<circle cx="${cx}" cy="${cy}" r="${r}" fill="#000" opacity="0"><animate attributeName="opacity" dur="8s" repeatCount="indefinite" calcMode="discrete" keyTimes="0;${k}" values="0;1"/></circle>`;

export const EATER = `<svg viewBox="0 0 250 185" role="img" aria-label="Orang gendut sedang lahap makan risol" xmlns="http://www.w3.org/2000/svg">
  <defs>
    <mask id="eatMask" maskUnits="userSpaceOnUse" x="-30" y="-24" width="60" height="48">
      <rect x="-30" y="-24" width="60" height="48" fill="#fff"/>
      ${bite(-16, 0, 7, 0.1)}${bite(-8, -1, 9, 0.35)}${bite(1, 1, 10, 0.6)}${bite(10, 0, 14, 0.85)}
    </mask>
  </defs>
  <ellipse cx="120" cy="177" rx="92" ry="6" fill="#000" opacity=".18"/>

  <!-- piring risol -->
  <ellipse cx="212" cy="162" rx="30" ry="9" fill="#EDEBF5"/><ellipse cx="212" cy="160" rx="22" ry="6" fill="#D6D1E8"/>
  <ellipse cx="203" cy="153" rx="12" ry="6.5" fill="#E3A042" stroke="#B8741F" stroke-width="1.6"/>
  <ellipse cx="222" cy="155" rx="12" ry="6.5" fill="#E3A042" stroke="#B8741F" stroke-width="1.6"/>

  <!-- badan -->
  <g class="eat-belly">
    <ellipse cx="120" cy="132" rx="66" ry="46" fill="#E8836B"/>
    <path d="M70 118 Q120 134 170 118" fill="none" stroke="#D56B52" stroke-width="2.5" stroke-linecap="round" opacity=".7"/>
    <path d="M62 140 Q120 160 178 140" fill="none" stroke="#D56B52" stroke-width="2.5" stroke-linecap="round" opacity=".6"/>
    <circle cx="120" cy="146" r="2.6" fill="#C95F47"/>
  </g>
  <!-- tangan kiri di perut -->
  <path d="M68 112 Q60 132 88 142" fill="none" stroke="#F6D2B0" stroke-width="15" stroke-linecap="round"/>
  <circle cx="68" cy="110" r="13" fill="#E8836B"/>

  <!-- kepala -->
  <g class="eat-head">
    <ellipse cx="120" cy="88" rx="31" ry="15" fill="#EBC49C"/>
    <ellipse cx="120" cy="60" rx="40" ry="35" fill="#F6D2B0"/>
    <circle cx="81" cy="62" r="8" fill="#F6D2B0"/><circle cx="159" cy="62" r="8" fill="#F6D2B0"/>
    <path d="M80 54 Q80 22 120 22 Q160 22 160 54 Q148 36 120 36 Q92 36 80 54Z" fill="#2E2A45"/>
    <circle cx="94" cy="72" r="9" fill="#F59A8E" opacity=".7"/><circle cx="146" cy="72" r="9" fill="#F59A8E" opacity=".7"/>
    <path d="M97 58 Q104 50 111 58" fill="none" stroke="#2E2A45" stroke-width="3.2" stroke-linecap="round"/>
    <path d="M129 58 Q136 50 143 58" fill="none" stroke="#2E2A45" stroke-width="3.2" stroke-linecap="round"/>
    <ellipse cx="120" cy="71" rx="9" ry="3" fill="#7A2E34">
      <animate attributeName="ry" dur="8s" repeatCount="indefinite" values="3;3;8;4;6;3;5;8;4;6;3;5;8;4;6;3;5;8;4;3;3"/>
    </ellipse>
  </g>

  <!-- tangan kanan (menyuap) -->
  <path d="M170 115 Q190 138 200 122" fill="none" stroke="#F6D2B0" stroke-width="15" stroke-linecap="round">
    <animate attributeName="d" dur="8s" repeatCount="indefinite" keyTimes="${T}"
      values="${seq('M170 115 Q190 138 200 122', 'M170 115 Q194 98 159 78').join(';')}"/>
  </path>
  <circle cx="170" cy="113" r="13" fill="#E8836B"/>

  <!-- risol di tangan -->
  <g transform="translate(${L})">
    <animateTransform attributeName="transform" type="translate" dur="8s" repeatCount="indefinite" keyTimes="${T}" values="${seq(L, M).join(';')}"/>
    <g mask="url(#eatMask)">
      <animate attributeName="opacity" dur="8s" repeatCount="indefinite" keyTimes="0;.06;1" values="0;1;1"/>
      <ellipse cx="0" cy="0" rx="17" ry="9.5" fill="#E3A042" stroke="#B8741F" stroke-width="2"/>
      <path d="M-11 -4 Q0 -8 11 -4" fill="none" stroke="#F4CB7C" stroke-width="2" stroke-linecap="round"/>
      <circle cx="-5" cy="2" r="1.1" fill="#F4CB7C"/><circle cx="3" cy="3" r="1.1" fill="#F4CB7C"/><circle cx="8" cy="0" r="1" fill="#B8741F"/><circle cx="-10" cy="1" r="1" fill="#B8741F"/>
    </g>
    <circle cx="8" cy="3" r="6.5" fill="#F6D2B0"/>
    <path d="M4 1 q4 -3 8 0" fill="none" stroke="#E2B48C" stroke-width="1.2" stroke-linecap="round"/>
  </g>

  ${crumb(0.8)}${crumb(2.8)}${crumb(4.8)}${crumb(6.8)}

  <text x="196" y="40" font-size="15" font-weight="800" fill="#F2C58C" opacity="0" transform="rotate(-8 196 40)" font-family="inherit">nyam!
    <animate attributeName="opacity" dur="8s" repeatCount="indefinite" keyTimes="0;.1;.2;.35;.45;.6;.7;.85;.95;1" values="0;1;0;1;0;1;0;1;0;0"/>
  </text>
</svg>`;
