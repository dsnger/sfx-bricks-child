<?php

declare(strict_types=1);

namespace SFX\CustomDashboard;

/**
 * Color utility class for HSL conversion and palette generation
 * 
 * Inspired by shadcn/ui's color system for generating semantic color palettes
 *
 * @package SFX_Bricks_Child_Theme
 */
class ColorUtils
{
    /** White text stays on brand colors from this contrast ratio (owner decision, 2026-12-28) */
    private const BRAND_CONTRAST = 3.0;

    /** Text on status colors always reaches this contrast ratio (WCAG AA) */
    private const STATUS_CONTRAST = 4.5;

    /**
     * Convert hex color to HSL values
     *
     * @param string $hex Hex color code (with or without #)
     * @return array{h: float, s: float, l: float} HSL values (h: 0-360, s: 0-100, l: 0-100)
     */
    public static function hexToHsl(string $hex): array
    {
        $hex = ltrim($hex, '#');
        
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        
        $r = hexdec(substr($hex, 0, 2)) / 255;
        $g = hexdec(substr($hex, 2, 2)) / 255;
        $b = hexdec(substr($hex, 4, 2)) / 255;
        
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;
        
        if ($max === $min) {
            $h = $s = 0;
        } else {
            $d = $max - $min;
            $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);
            
            switch ($max) {
                case $r:
                    $h = (($g - $b) / $d + ($g < $b ? 6 : 0)) / 6;
                    break;
                case $g:
                    $h = (($b - $r) / $d + 2) / 6;
                    break;
                case $b:
                    $h = (($r - $g) / $d + 4) / 6;
                    break;
                default:
                    $h = 0;
            }
        }
        
        return [
            'h' => round($h * 360, 1),
            's' => round($s * 100, 1),
            'l' => round($l * 100, 1),
        ];
    }

    /**
     * Convert HSL to hex color
     *
     * @param float $h Hue (0-360)
     * @param float $s Saturation (0-100)
     * @param float $l Lightness (0-100)
     * @return string Hex color code with #
     */
    public static function hslToHex(float $h, float $s, float $l): string
    {
        $h = $h / 360;
        $s = $s / 100;
        $l = $l / 100;
        
        if ($s === 0.0) {
            $r = $g = $b = $l;
        } else {
            $q = $l < 0.5 ? $l * (1 + $s) : $l + $s - $l * $s;
            $p = 2 * $l - $q;
            $r = self::hueToRgb($p, $q, $h + 1/3);
            $g = self::hueToRgb($p, $q, $h);
            $b = self::hueToRgb($p, $q, $h - 1/3);
        }
        
        return sprintf('#%02x%02x%02x', 
            (int) round($r * 255), 
            (int) round($g * 255), 
            (int) round($b * 255)
        );
    }

    /**
     * Helper for HSL to RGB conversion
     */
    private static function hueToRgb(float $p, float $q, float $t): float
    {
        if ($t < 0) $t += 1;
        if ($t > 1) $t -= 1;
        if ($t < 1/6) return $p + ($q - $p) * 6 * $t;
        if ($t < 1/2) return $q;
        if ($t < 2/3) return $p + ($q - $p) * (2/3 - $t) * 6;
        return $p;
    }

    /**
     * Format HSL values as CSS string (without hsl() wrapper for CSS variables)
     *
     * @param array{h: float, s: float, l: float} $hsl
     * @return string e.g., "222.2 84% 4.9%"
     */
    public static function hslToCssValue(array $hsl): string
    {
        return sprintf('%s %s%% %s%%', $hsl['h'], $hsl['s'], $hsl['l']);
    }

    /**
     * Calculate relative luminance of a color
     *
     * @param string $hex Hex color code
     * @return float Luminance value (0-1)
     */
    private static function getLuminance(string $hex): float
    {
        $hex = ltrim($hex, '#');
        
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        
        $r = hexdec(substr($hex, 0, 2)) / 255;
        $g = hexdec(substr($hex, 2, 2)) / 255;
        $b = hexdec(substr($hex, 4, 2)) / 255;
        
        $r = $r <= 0.03928 ? $r / 12.92 : pow(($r + 0.055) / 1.055, 2.4);
        $g = $g <= 0.03928 ? $g / 12.92 : pow(($g + 0.055) / 1.055, 2.4);
        $b = $b <= 0.03928 ? $b / 12.92 : pow(($b + 0.055) / 1.055, 2.4);
        
        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    /**
     * Lowest contrast ratio (WCAG, 1 to 21) of a text color over the given surfaces
     *
     * @param string $hex Text hex color
     * @param array<int, string> $surfaces Surface hex colors
     */
    private static function lowestContrast(string $hex, array $surfaces): float
    {
        $text = self::getLuminance($hex);
        return min(array_map(static function (string $surface) use ($text): float {
            $luminance = self::getLuminance($surface);
            return (max($text, $luminance) + 0.05) / (min($text, $luminance) + 0.05);
        }, $surfaces));
    }

    /**
     * Get the readable text color (black or white) for the surfaces it stands on
     *
     * White stays while it reaches $keepWhiteFrom on every surface; otherwise the one with the higher contrast wins.
     *
     * @param array<int, string> $surfaces Surface hex colors, several for a gradient
     * @param float $keepWhiteFrom Contrast ratio from which white stays
     * @return string Foreground hex color
     */
    public static function getReadableForeground(array $surfaces, float $keepWhiteFrom = self::BRAND_CONTRAST): string
    {
        $white = self::lowestContrast('#ffffff', $surfaces);
        return $white >= $keepWhiteFrom || $white >= self::lowestContrast('#000000', $surfaces) ? '#ffffff' : '#000000';
    }

    /**
     * Shift a color's lightness until it is readable as text on the given surfaces
     *
     * @param array{h: float, s: float, l: float} $hsl
     * @param array<int, string> $surfaces Surface hex colors, all light or all dark
     * @return array{h: float, s: float, l: float}
     */
    private static function getReadableText(array $hsl, array $surfaces): array
    {
        $step = self::getReadableForeground($surfaces) === '#ffffff' ? 1 : -1;
        for ($l = $hsl['l']; $l >= 0 && $l <= 100; $l += $step) {
            $hsl['l'] = $l;
            // 4.6 instead of 4.5: reserve for rounding in the browser.
            if (self::lowestContrast(self::hslToHex($hsl['h'], $hsl['s'], $l), $surfaces) >= 4.6) {
                break;
            }
        }
        return $hsl;
    }

    /**
     * Mix a color into a surface, like a CSS background with that opacity
     *
     * @param string $hex Six-digit hex color
     * @param string $surface Six-digit hex color below it
     * @param float $alpha Opacity (0-1)
     * @return string Hex color
     */
    private static function tint(string $hex, string $surface, float $alpha): string
    {
        $mixed = '#';
        foreach ([1, 3, 5] as $i) {
            $mixed .= sprintf('%02x', (int) round(hexdec(substr($hex, $i, 2)) * $alpha + hexdec(substr($surface, $i, 2)) * (1 - $alpha)));
        }
        return $mixed;
    }

    /**
     * Generate a complete semantic color palette from a primary color
     *
     * @param string $primaryHex Primary brand color
     * @param string $mode 'light' or 'dark'
     * @param array<string, string> $statusColors Optional custom status colors (success, warning, error hex values)
     * @param array<string, string> $brandOverrides Optional brand overrides: 'secondary' and/or 'accent' hex values
     * @return array<string, array{h: float, s: float, l: float}> Semantic color palette
     */
    public static function generatePalette(string $primaryHex, string $mode = 'light', array $statusColors = [], array $brandOverrides = []): array
    {
        $primary = self::hexToHsl($primaryHex);
        $isDark = $mode === 'dark';
        
        // Base neutrals derived from primary hue
        $baseHue = $primary['h'];
        $baseSat = min($primary['s'] * 0.15, 15); // Very desaturated for neutrals
        
        // Parse custom status colors or use defaults
        $successHsl = isset($statusColors['success']) 
            ? self::hexToHsl($statusColors['success']) 
            : ['h' => 142, 's' => 76, 'l' => $isDark ? 45 : 36];
        
        $warningHsl = isset($statusColors['warning']) 
            ? self::hexToHsl($statusColors['warning']) 
            : ['h' => 38, 's' => 92, 'l' => 50];
        
        $errorHsl = isset($statusColors['error']) 
            ? self::hexToHsl($statusColors['error']) 
            : ['h' => 0, 's' => $isDark ? 62 : 84, 'l' => $isDark ? 50 : 60];
        
        // Adjust lightness for dark mode if needed
        if ($isDark) {
            // Ensure status colors are visible in dark mode
            $successHsl['l'] = max($successHsl['l'], 45);
            $warningHsl['l'] = max($warningHsl['l'], 50);
            $errorHsl['l'] = max($errorHsl['l'], 50);
        }
        
        if ($isDark) {
            // Dark mode palette
            $palette = [
                // Background colors
                'background' => ['h' => $baseHue, 's' => $baseSat, 'l' => 7],
                'foreground' => ['h' => $baseHue, 's' => 5, 'l' => 95],
                
                // Card colors
                'card' => ['h' => $baseHue, 's' => $baseSat, 'l' => 10],
                'card-foreground' => ['h' => $baseHue, 's' => 5, 'l' => 95],
                
                // Popover (same as card in most cases)
                'popover' => ['h' => $baseHue, 's' => $baseSat, 'l' => 10],
                'popover-foreground' => ['h' => $baseHue, 's' => 5, 'l' => 95],
                
                // Primary (brand color, slightly adjusted for dark mode)
                'primary' => ['h' => $primary['h'], 's' => min($primary['s'], 85), 'l' => max($primary['l'], 55)],
                
                // Secondary (muted version of primary)
                'secondary' => ['h' => $baseHue, 's' => $baseSat + 5, 'l' => 18],
                
                // Muted colors
                'muted' => ['h' => $baseHue, 's' => $baseSat, 'l' => 18],
                'muted-foreground' => ['h' => $baseHue, 's' => 5, 'l' => 65],
                
                // Accent
                'accent' => ['h' => $baseHue, 's' => $baseSat + 5, 'l' => 18],
                
                // Destructive (error color)
                'destructive' => $errorHsl,
                
                // Border and input
                'border' => ['h' => $baseHue, 's' => $baseSat, 'l' => 20],
                'input' => ['h' => $baseHue, 's' => $baseSat, 'l' => 20],
                'ring' => ['h' => $primary['h'], 's' => $primary['s'], 'l' => 55],
                
                // Chart colors (derived from primary)
                'chart-1' => ['h' => $primary['h'], 's' => 70, 'l' => 55],
                'chart-2' => ['h' => fmod($primary['h'] + 30, 360), 's' => 65, 'l' => 50],
                'chart-3' => ['h' => fmod($primary['h'] + 60, 360), 's' => 60, 'l' => 55],
                'chart-4' => ['h' => fmod($primary['h'] + 180, 360), 's' => 55, 'l' => 50],
                'chart-5' => ['h' => fmod($primary['h'] + 270, 360), 's' => 60, 'l' => 55],
                
                // Status colors
                'success' => $successHsl,
                'warning' => $warningHsl,
                'error' => $errorHsl,
                'info' => ['h' => 199, 's' => 89, 'l' => 48],
            ];
        } else {
            // Light mode palette
            $palette = [
                // Background colors
                'background' => ['h' => $baseHue, 's' => $baseSat, 'l' => 100],
                'foreground' => ['h' => $baseHue, 's' => 50, 'l' => 10],
                
                // Card colors
                'card' => ['h' => $baseHue, 's' => $baseSat, 'l' => 100],
                'card-foreground' => ['h' => $baseHue, 's' => 50, 'l' => 10],
                
                // Popover
                'popover' => ['h' => $baseHue, 's' => $baseSat, 'l' => 100],
                'popover-foreground' => ['h' => $baseHue, 's' => 50, 'l' => 10],
                
                // Primary (brand color)
                'primary' => $primary,
                
                // Secondary
                'secondary' => ['h' => $baseHue, 's' => $baseSat + 10, 'l' => 96],
                
                // Muted colors
                'muted' => ['h' => $baseHue, 's' => $baseSat + 10, 'l' => 96],
                'muted-foreground' => ['h' => $baseHue, 's' => 10, 'l' => 45],
                
                // Accent
                'accent' => ['h' => $baseHue, 's' => $baseSat + 10, 'l' => 96],
                
                // Destructive (error color)
                'destructive' => $errorHsl,
                
                // Border and input
                'border' => ['h' => $baseHue, 's' => $baseSat + 5, 'l' => 90],
                'input' => ['h' => $baseHue, 's' => $baseSat + 5, 'l' => 90],
                'ring' => ['h' => $primary['h'], 's' => $primary['s'], 'l' => $primary['l']],
                
                // Chart colors
                'chart-1' => ['h' => $primary['h'], 's' => 75, 'l' => 50],
                'chart-2' => ['h' => fmod($primary['h'] + 30, 360), 's' => 70, 'l' => 45],
                'chart-3' => ['h' => fmod($primary['h'] + 60, 360), 's' => 65, 'l' => 50],
                'chart-4' => ['h' => fmod($primary['h'] + 180, 360), 's' => 60, 'l' => 45],
                'chart-5' => ['h' => fmod($primary['h'] + 270, 360), 's' => 65, 'l' => 50],
                
                // Status colors
                'success' => $successHsl,
                'warning' => $warningHsl,
                'error' => $errorHsl,
                'info' => ['h' => 199, 's' => 89, 'l' => 48],
            ];
        }

        // Apply user-picked secondary/accent overrides so the dashboard's
        // semantic --secondary / --accent reflect the brand pickers, not just
        // tints derived from primary.
        foreach (['secondary', 'accent'] as $key) {
            if (empty($brandOverrides[$key])) {
                continue;
            }
            $hex = $brandOverrides[$key];
            $hsl = self::hexToHsl($hex);
            if ($isDark) {
                // Keep user's hue/saturation, clamp lightness near the
                // auto-derived dark surface baseline (l=18) so user picks
                // sit alongside muted/secondary surfaces without blowing out.
                $hsl['l'] = max(15, min($hsl['l'], 25));
            }
            $palette[$key] = $hsl;
        }

        $hex = static fn(string $name): string => self::hslToHex($palette[$name]['h'], $palette[$name]['s'], $palette[$name]['l']);

        // Text on the filled colors.
        foreach (['primary', 'secondary', 'accent', 'success', 'warning', 'destructive', 'error', 'info'] as $name) {
            $keep_white_from = in_array($name, ['primary', 'secondary', 'accent'], true) ? self::BRAND_CONTRAST : self::STATUS_CONTRAST;
            $palette[$name . '-foreground'] = self::hexToHsl(self::getReadableForeground([$hex($name)], $keep_white_from));
        }

        // The same colors as text: on the card, on the muted surface, and on the tinted badges and boxes of
        // dashboard-style.css: at most a 25 % tint of the color itself on a 10 % box of it or of a status color.
        foreach (['primary', 'success', 'warning', 'destructive'] as $name) {
            $surfaces = [$hex('card'), $hex('muted'), self::tint($hex($name), $hex('muted'), 0.1)];
            foreach ([$name, 'success', 'warning', 'destructive'] as $box) {
                $box_color = self::tint($hex($box), $hex('card'), 0.1);
                $surfaces[] = $box_color;
                $surfaces[] = self::tint($hex($name), $box_color, 0.25);
            }
            $palette[$name . '-text'] = self::getReadableText($palette[$name], $surfaces);
        }
        $palette['muted-foreground'] = self::getReadableText($palette['muted-foreground'], [
            $hex('card'),
            $hex('muted'),
            self::tint($hex('primary'), $hex('card'), 0.1),
        ]);

        return $palette;
    }

    /**
     * Generate CSS custom properties string from palette
     *
     * @param array<string, array{h: float, s: float, l: float}> $palette
     * @return string CSS custom properties
     */
    public static function paletteToCss(array $palette): string
    {
        $css = '';
        foreach ($palette as $name => $hsl) {
            $css .= sprintf("  --%s: %s;\n", $name, self::hslToCssValue($hsl));
        }
        return $css;
    }

    /**
     * Generate the header gradient based on primary color
     *
     * @param string $primaryHex Primary hex color
     * @param string $mode 'light' or 'dark'
     * @return string CSS gradient value
     */
    public static function generateHeaderGradient(string $primaryHex, string $mode = 'light'): string
    {
        $hsl = self::hexToHsl($primaryHex);
        
        // Create gradient from primary to a shifted hue
        $startColor = $primaryHex;
        $endHue = fmod($hsl['h'] + 30, 360);
        $endSat = $mode === 'dark' ? min($hsl['s'], 70) : $hsl['s'];
        $endLight = $mode === 'dark' ? max($hsl['l'], 45) : max($hsl['l'] - 10, 30);
        $endColor = self::hslToHex($endHue, $endSat, $endLight);
        
        return "linear-gradient(135deg, {$startColor} 0%, {$endColor} 100%)";
    }
}

