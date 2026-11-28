<?php
// Generates placeholder SVG artwork for seeded menu items.
// Managers replace these with real photos via Menu > Edit > Upload image.
$items = [
  'student-meal'=>['🍛','#1f5135','#2f7a4f'], 'musubi'=>['🍙','#3b2f2a','#6b4f3a'],
  'siopao'=>['🥟','#7a5a2f','#c9a15a'], 'ensaymada'=>['🥐','#8a5a1f','#e0a64a'],
  'pandesal'=>['🍞','#4b2a5a','#8a5aa6'], 'turon'=>['🍌','#8a6a10','#e7c33a'],
  'eggpie'=>['🥧','#8a5a10','#f0b84a'], 'mango-shake'=>['🥭','#b3640c','#f4b13d'],
  'choco-shake'=>['🍫','#3a2318','#6e4430'], 'can-cola'=>['🥤','#8a1c1c','#d63a3a'],
  'can-orange'=>['🍊','#b35a0c','#f28c28'], 'buko'=>['🥥','#2f5a2f','#7fae5a'],
  'calamansi'=>['🍋','#4f6a10','#b7cf3a'], 'water'=>['💧','#1c4f7a','#4aa3d6'],
  'ulam-sinigang'=>['🍲','#5a3a10','#c97a2a'], 'ulam-adobo'=>['🍗','#4a2a12','#8a5226'],
  'ulam-tinola'=>['🍜','#5a6a1c','#b3c24a'], 'ulam-caldereta'=>['🥘','#7a1f12','#c2462a'],
  'ulam-monggo'=>['🫘','#3f5a1f','#86a64a'], 'ulam-pinakbet'=>['🥬','#1f5a2f','#4fa65a'],
  'ulam-tilapia'=>['🐟','#1f4a5a','#4a93a6'], 'ulam-torta'=>['🍆','#3a1f4a','#7a4a96'],
];
$dir = __DIR__ . '/../public/assets/img/menu/';
foreach ($items as $name => [$emoji, $c1, $c2]) {
  $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 300" role="img">
  <defs>
    <radialGradient id="g" cx="35%" cy="30%" r="90%"><stop offset="0" stop-color="$c2"/><stop offset="1" stop-color="$c1"/></radialGradient>
    <radialGradient id="p" cx="50%" cy="45%" r="55%"><stop offset="0" stop-color="#ffffff"/><stop offset="1" stop-color="#e9e4da"/></radialGradient>
  </defs>
  <rect width="400" height="300" fill="url(#g)"/>
  <circle cx="330" cy="40" r="70" fill="#ffffff" opacity=".07"/>
  <circle cx="60" cy="270" r="90" fill="#000000" opacity=".08"/>
  <ellipse cx="200" cy="168" rx="118" ry="100" fill="#000" opacity=".18"/>
  <circle cx="200" cy="155" r="108" fill="url(#p)"/>
  <circle cx="200" cy="155" r="84" fill="none" stroke="#d9d2c4" stroke-width="2"/>
  <text x="200" y="190" font-size="104" text-anchor="middle" font-family="Apple Color Emoji, Segoe UI Emoji, Noto Color Emoji, sans-serif">$emoji</text>
</svg>
SVG;
  file_put_contents($dir . $name . '.svg', $svg);
}
echo count($items), " images written\n";
