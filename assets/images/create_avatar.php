<?php
$im = imagecreatetruecolor(128, 128);
$bg = imagecolorallocate($im, 99, 102, 241); // indigo 500
$fg = imagecolorallocate($im, 255, 255, 255);
imagefill($im, 0, 0, $bg);
// Draw simple user silhouette
imagefilledellipse($im, 64, 45, 40, 40, $fg);
imagefilledarc($im, 64, 110, 80, 60, 180, 360, $fg, IMG_ARC_PIE);
imagepng($im, __DIR__ . '/default-avatar.png');
imagedestroy($im);
echo "Avatar generated successfully.\n";
?>
