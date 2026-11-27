<?php

namespace Peter9x\LaravelPwa\Icons;

use GdImage;
use InvalidArgumentException;
use Peter9x\LaravelPwa\Support\Assets;
use RuntimeException;

/**
 * Generates every PWA image from a single source icon, using GD.
 */
class IconGenerator
{
    public const MINIMUM_SOURCE_SIZE = 512;

    public function __construct(protected Assets $assets) {}

    /**
     * @param  string  $source  Absolute path of the source icon (PNG, JPEG, WebP or GIF).
     * @param  string  $background  Hex colour used behind maskable / Apple icons and splash screens.
     * @param  float  $padding  Padding of maskable icons, as a fraction of the icon size (0.1 = 80% safe zone).
     * @param  string|null  $backgroundImage  Absolute path of an image used as splash screen background.
     * @return list<string> Generated file names.
     */
    public function generate(
        string $source,
        string $background = '#ffffff',
        float $padding = 0.1,
        ?string $backgroundImage = null,
        bool $splash = true,
    ): array {
        if (! extension_loaded('gd')) {
            throw new RuntimeException('The GD extension is required to generate icons.');
        }

        if ($padding < 0 || $padding >= 0.5) {
            throw new InvalidArgumentException('The padding must be between 0 and 0.5.');
        }

        $icon = $this->load($source);

        if (min(imagesx($icon), imagesy($icon)) < self::MINIMUM_SOURCE_SIZE) {
            throw new InvalidArgumentException(sprintf(
                'The source icon must be at least %1$dx%1$d pixels (got %2$dx%3$d).',
                self::MINIMUM_SOURCE_SIZE, imagesx($icon), imagesy($icon)
            ));
        }

        $color = $this->parseColor($background);
        $directory = $this->assets->directory();

        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new RuntimeException("Unable to create the [{$directory}] directory.");
        }

        $generated = [];

        foreach (Assets::ICONS as [$file, $size, $purpose]) {
            $canvas = $purpose === 'maskable'
                ? $this->canvas($size, $size, $color)
                : $this->canvas($size, $size, null);

            $this->drawCentered($canvas, $icon, $purpose === 'maskable' ? $padding : 0.0);
            $generated[] = $this->save($canvas, $file);
        }

        // iOS does not support transparency: always flatten on the background colour.
        $apple = $this->canvas(180, 180, $color);
        $this->drawCentered($apple, $icon, $this->hasTransparency($icon) ? $padding : 0.0);
        $generated[] = $this->save($apple, Assets::APPLE_TOUCH_ICON);

        $favicon = $this->canvas(32, 32, null);
        $this->drawCentered($favicon, $icon, 0.0);
        $generated[] = $this->save($favicon, Assets::FAVICON);

        if ($splash) {
            $backdrop = $backgroundImage ? $this->load($backgroundImage) : null;

            foreach (Assets::SPLASH_SCREENS as [$width, $height, $ratio]) {
                $canvas = $this->canvas($width * $ratio, $height * $ratio, $color);

                if ($backdrop) {
                    $this->drawCover($canvas, $backdrop);
                }

                // The icon takes a quarter of the shortest side.
                $this->drawCentered($canvas, $icon, 0.375);
                $generated[] = $this->save($canvas, Assets::splashFile($width, $height, $ratio));
            }
        }

        return $generated;
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    public function parseColor(string $hex): array
    {
        $hex = ltrim(trim($hex), '#');

        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        if (! preg_match('/^[0-9a-fA-F]{6}$/', $hex)) {
            throw new InvalidArgumentException("Invalid colour [#{$hex}]: use the #rrggbb format.");
        }

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    protected function load(string $path): GdImage
    {
        if (! is_file($path)) {
            throw new InvalidArgumentException("Image [{$path}] not found.");
        }

        $image = @imagecreatefromstring((string) file_get_contents($path));

        if (! $image instanceof GdImage) {
            throw new InvalidArgumentException("Image [{$path}] could not be read (use PNG, JPEG, WebP or GIF).");
        }

        imagepalettetotruecolor($image);
        imagealphablending($image, true);
        imagesavealpha($image, true);

        return $image;
    }

    /**
     * @param  array{0: int, 1: int, 2: int}|null  $color  Null for a transparent canvas.
     */
    protected function canvas(int $width, int $height, ?array $color): GdImage
    {
        $canvas = imagecreatetruecolor($width, $height);
        imagesavealpha($canvas, true);
        imagealphablending($canvas, false);

        $fill = $color === null
            ? imagecolorallocatealpha($canvas, 0, 0, 0, 127)
            : imagecolorallocate($canvas, $color[0], $color[1], $color[2]);

        imagefilledrectangle($canvas, 0, 0, $width - 1, $height - 1, $fill);
        imagealphablending($canvas, true);

        return $canvas;
    }

    /**
     * Draw the image centred, "contained" in the canvas minus the padding
     * (a fraction of the shortest canvas side, applied on each side).
     */
    protected function drawCentered(GdImage $canvas, GdImage $image, float $padding): void
    {
        $canvasWidth = imagesx($canvas);
        $canvasHeight = imagesy($canvas);
        $box = (int) round(min($canvasWidth, $canvasHeight) * (1 - 2 * $padding));

        $scale = min($box / imagesx($image), $box / imagesy($image));
        $width = max(1, (int) round(imagesx($image) * $scale));
        $height = max(1, (int) round(imagesy($image) * $scale));

        imagecopyresampled(
            $canvas, $image,
            intdiv($canvasWidth - $width, 2), intdiv($canvasHeight - $height, 2), 0, 0,
            $width, $height, imagesx($image), imagesy($image)
        );
    }

    /**
     * Fill the whole canvas with the image, cropping what overflows.
     */
    protected function drawCover(GdImage $canvas, GdImage $image): void
    {
        $canvasWidth = imagesx($canvas);
        $canvasHeight = imagesy($canvas);
        $scale = max($canvasWidth / imagesx($image), $canvasHeight / imagesy($image));

        $sourceWidth = (int) round($canvasWidth / $scale);
        $sourceHeight = (int) round($canvasHeight / $scale);

        imagecopyresampled(
            $canvas, $image,
            0, 0,
            intdiv(imagesx($image) - $sourceWidth, 2), intdiv(imagesy($image) - $sourceHeight, 2),
            $canvasWidth, $canvasHeight, $sourceWidth, $sourceHeight
        );
    }

    protected function hasTransparency(GdImage $image): bool
    {
        // Sampling the four corners is enough to tell a full-bleed icon from a cut-out one.
        $width = imagesx($image) - 1;
        $height = imagesy($image) - 1;

        foreach ([[0, 0], [$width, 0], [0, $height], [$width, $height]] as [$x, $y]) {
            if (((imagecolorat($image, $x, $y) >> 24) & 0x7F) > 0) {
                return true;
            }
        }

        return false;
    }

    protected function save(GdImage $canvas, string $file): string
    {
        if (! imagepng($canvas, $this->assets->path($file), 9)) {
            throw new RuntimeException("Unable to write [{$file}].");
        }

        return $file;
    }
}
