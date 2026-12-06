<?php

declare(strict_types=1);

namespace Bugo\Iris\Serializers;

use Bugo\Iris\Converters\ModelConverter;
use Bugo\Iris\Converters\SpaceConverter;
use Bugo\Iris\Encoders\HexEncoder;
use Bugo\Iris\Encoders\HexNormalizer;
use Bugo\Iris\Exceptions\UnsupportedColorSpace;
use Bugo\Iris\LiteralParser;
use Bugo\Iris\NamedColors;
use Bugo\Iris\Operations\ColorMixResolver;
use Bugo\Iris\Operations\InterpolationColor;
use Bugo\Iris\SpaceRouter;
use Bugo\Iris\Spaces\RgbColor;
use Closure;
use LogicException;

use function abs;
use function ctype_space;
use function explode;
use function in_array;
use function is_numeric;
use function ltrim;
use function min;
use function round;
use function str_contains;
use function str_ends_with;
use function str_replace;
use function str_starts_with;
use function strcspn;
use function strlen;
use function strpos;
use function strtolower;
use function substr;
use function trim;

use const M_PI;

final readonly class Serializer
{
    private const ROUND_EPSILON = 1e-9;

    public function __construct(
        private HexNormalizer $hexColorNormalizer = new HexNormalizer(),
        private HexEncoder $hexColorEncoder = new HexEncoder(),
        private SpaceConverter $colorSpaceConverter = new SpaceConverter(),
        private SpaceRouter $colorSpaceRouter = new SpaceRouter(),
        private LiteralParser $literalParser = new LiteralParser(),
        // Retained for callers using the original constructor signature.
        ModelConverter $colorModelConverter = new ModelConverter(),
    ) {}

    public function serialize(string $value, bool $outputHexColors): string
    {
        $normalizedHex = $this->hexColorNormalizer->normalize($value);

        if ($normalizedHex !== null) {
            return $normalizedHex;
        }

        if (! $outputHexColors) {
            return $value;
        }

        $trimmed = trim($value);

        // CSS Level 4: 'none' in legacy comma syntax is a syntax error — preserve as-is
        if ($this->isLegacyColorWithNone($trimmed)) {
            return $value;
        }

        try {
            $color = $this->parseFunctionalColor($trimmed);
            if ($color instanceof InterpolationColor) {
                [$first, $second, $third] = $color->channels;

                [$red, $green, $blue] = $this->colorSpaceRouter->convertChannels(
                    $color->space,
                    'srgb',
                    $first ?? 0.0,
                    $second ?? 0.0,
                    $third ?? 0.0,
                );

                return $this->encodeHex(new RgbColor($red, $green, $blue, $color->alpha ?? 0.0));
            }
        } catch (UnsupportedColorSpace) {
            return $value;
        }

        return $color === ColorParsingStatus::Invalid ? '#000' : $value;
    }

    private function parseFunctionalColor(string $value): InterpolationColor|ColorParsingStatus|null
    {
        $open = strpos($value, '(');
        if ($open === false || ! str_ends_with($value, ')')) {
            return null;
        }

        $name  = strtolower(substr($value, 0, $open));
        $inner = substr($value, $open + 1, -1);

        if ($name !== 'color-mix' && $this->hasDeferredComponents($inner)) {
            return ColorParsingStatus::Deferred;
        }

        $color = match ($name) {
            'rgb', 'rgba'                  => $this->parseRgbFunction($inner, $name === 'rgba'),
            'hsl', 'hsla', 'hwb'           => $this->parseHueColorFunction($inner, $name),
            'lab', 'lch', 'oklab', 'oklch' => $this->parsePerceptualFunction($inner, $name),
            'color'                        => $this->parseColorFunction($inner),
            'color-mix'                    => $this->parseColorMixFunction($inner),
            default                        => ColorParsingStatus::Deferred,
        };

        return $color ?? ColorParsingStatus::Invalid;
    }

    private function hasDeferredComponents(string $content): bool
    {
        $content    = ltrim($content);
        $firstToken = substr($content, 0, strcspn($content, " \t\r\n\f"));

        return str_contains($content, '(') || strtolower($firstToken) === 'from';
    }

    private function parseRgbFunction(string $inner, bool $expectsAlpha): ?InterpolationColor
    {
        if (str_contains($inner, ',')) {
            $parsed = $this->parseLegacyThreeChannelFunction(
                $inner,
                $expectsAlpha,
                $this->parseRgbChannel(...),
                $this->parseRgbChannel(...),
                $this->parseRgbChannel(...),
            );

            if ($parsed === null) {
                return null;
            }

            [$red, $green, $blue, $alpha] = $parsed;

            return new InterpolationColor('srgb', [$red, $green, $blue], $alpha);
        }

        return $this->parseModernColor($inner, 'srgb', $this->parseRgbChannel(...));
    }

    private function parseHueColorFunction(string $inner, string $name): ?InterpolationColor
    {
        if ($name !== 'hwb' && str_contains($inner, ',')) {
            $parsed = $this->parseLegacyThreeChannelFunction(
                $inner,
                $name === 'hsla',
                $this->parseHue(...),
                $this->parsePercent(...),
                $this->parsePercent(...),
            );

            if ($parsed === null) {
                return null;
            }

            [$hue, $saturation, $lightness, $alpha] = $parsed;

            return new InterpolationColor('hsl', [$hue, $saturation, $lightness], $alpha);
        }

        return $this->parseModernColor(
            $inner,
            $name === 'hwb' ? 'hwb' : 'hsl',
            fn(string $token, int $index): ?float => $index === 0 ? $this->parseHue($token) : $this->parsePercent($token),
        );
    }

    private function parsePerceptualFunction(string $inner, string $space): ?InterpolationColor
    {
        // Preserve the serializer's existing comma syntax for perceptual colors.
        if (str_contains($inner, ',') && ! str_contains($inner, '/')) {
            $inner = str_replace(',', ' ', $inner);
        }

        return $this->parseModernColor(
            $inner,
            $space,
            function (string $token, int $index) use ($space): ?float {
                if (strtolower($token) === 'none') {
                    return null;
                }

                $channel =
                    $index === 2 && ($space === 'lch' || $space === 'oklch')
                        ? $this->parseHue($token)
                        : $this->parseSpaceChannel($token, $space, $index);

                return $channel ?? 0.0;
            },
        );
    }

    private function parseColorFunction(string $inner): ?InterpolationColor
    {
        $inner     = ltrim($inner);
        $separator = strcspn($inner, " \t\r\n\f");

        return $this->parseModernColor(
            substr($inner, $separator),
            strtolower(substr($inner, 0, $separator)),
            $this->parseNumberOrPercentage(...),
        );
    }

    /** @param Closure(string, int): ?float $parseChannel */
    private function parseModernColor(string $inner, string $space, Closure $parseChannel): ?InterpolationColor
    {
        [$parts, $alphaToken] = $this->splitSpaceSeparatedChannelsWithAlpha($inner, 3);

        if ($parts === null) {
            return null;
        }

        $alpha = $alphaToken === null ? 1.0 : $this->parseNumberOrPercentage($alphaToken);
        if ($alpha === null && strtolower($alphaToken ?? '') !== 'none') {
            return null;
        }

        $channels = [null, null, null];
        foreach ([0, 1, 2] as $index) {
            $token   = $parts[$index];
            $channel = $parseChannel($token, $index);
            if ($channel === null && strtolower($token) !== 'none') {
                return null;
            }

            $channels[$index] = $channel;
        }

        return new InterpolationColor(
            $space,
            $channels,
            $alpha === null ? null : $this->colorSpaceConverter->clamp($alpha, 1.0),
        );
    }

    private function parseColorMixFunction(string $inner): InterpolationColor|ColorParsingStatus|null
    {
        $separator = strpos($inner, ',');
        if ($separator === false) {
            return null;
        }

        $method = $this->splitWhitespace(strtolower(substr($inner, 0, $separator)));
        if (($method[0] ?? null) !== 'in' || ! isset($method[1])) {
            return null;
        }

        $space     = $method[1];
        $hueMethod = $method[2] ?? 'shorter';

        if (
            count($method) !== 2
            && (
                count($method) !== 4
                || $method[3] !== 'hue'
                || ! in_array($space, ['hsl', 'hwb', 'lch', 'oklch'], true)
                || ! in_array($hueMethod, ['shorter', 'longer', 'increasing', 'decreasing'], true)
            )
        ) {
            return null;
        }

        if (! $this->colorSpaceRouter->supports($space)) {
            return str_starts_with($space, '--') ? ColorParsingStatus::Deferred : null;
        }

        $operands  = substr($inner, $separator + 1);
        $separator = $this->findLastTopLevelCharacter($operands, ',');

        if ($separator === null) {
            return null;
        }

        $left = substr($operands, 0, $separator);

        if ($this->findLastTopLevelCharacter($left, ',') !== null) {
            return ColorParsingStatus::Deferred;
        }

        // @mago-format-ignore-next
        [$a, $leftWeight]  = $this->parseColorWithPercentage($left);
        [$b, $rightWeight] = $this->parseColorWithPercentage(substr($operands, $separator + 1));

        if ($a === ColorParsingStatus::Deferred || $b === ColorParsingStatus::Deferred) {
            return ColorParsingStatus::Deferred;
        }

        if (! $a instanceof InterpolationColor || ! $b instanceof InterpolationColor) {
            return null;
        }

        $leftWeight  ??= 1.0 - ($rightWeight ?? 0.5);
        $rightWeight ??= 1.0 - $leftWeight;

        $total = $leftWeight + $rightWeight;

        if ($total === 0.0) {
            return ColorParsingStatus::Deferred;
        }

        $resolver = new ColorMixResolver($this->colorSpaceConverter, $this->colorSpaceRouter);
        $mixed    = $resolver->mixInSpace($a, $b, $space, $leftWeight / $total, $hueMethod);

        return new InterpolationColor(
            $mixed->space,
            $mixed->channels,
            $mixed->alpha === null ? null : $mixed->alpha * min($total, 1.0),
        );
    }

    /**
     * @return array{0: ?list<string>, 1: ?string}
     */
    private function splitSpaceSeparatedChannelsWithAlpha(string $inner, int $expectedCount): array
    {
        [$channels, $alphaToken] = $this->splitSlash($inner);

        if ($channels === null) {
            return [null, null];
        }

        $parts = $this->splitWhitespace($channels);

        if (count($parts) !== $expectedCount) {
            return [null, null];
        }

        return [$parts, $alphaToken];
    }

    /**
     * @param Closure(string): ?float $parser1
     * @param Closure(string): ?float $parser2
     * @param Closure(string): ?float $parser3
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     */
    private function parseLegacyThreeChannelFunction(
        string $inner,
        bool $expectsAlpha,
        Closure $parser1,
        Closure $parser2,
        Closure $parser3,
    ): ?array {
        $parts = $this->splitCommaSeparated($inner);

        if (count($parts) !== ($expectsAlpha ? 4 : 3)) {
            return null;
        }

        $value1 = $parser1($parts[0]);
        $value2 = $parser2($parts[1]);
        $value3 = $parser3($parts[2]);

        if ($value1 === null || $value2 === null || $value3 === null) {
            return null;
        }

        if (! $expectsAlpha) {
            return [$value1, $value2, $value3, 1.0];
        }

        $alpha = $this->parseNumberOrPercentage($parts[3]);

        if ($alpha === null) {
            return null;
        }

        return [$value1, $value2, $value3, $this->colorSpaceConverter->clamp($alpha, 1.0)];
    }

    private function parseSpaceChannel(string $token, string $space, int $channelIndex): ?float
    {
        if (str_ends_with($token, '%')) {
            $number = $this->parseNumeric(substr($token, 0, -1));

            if ($number === null) {
                return null;
            }

            return ($number / 100.0) * $this->percentReference($space, $channelIndex);
        }

        return $this->parseNumeric($token);
    }

    private function percentReference(string $space, int $channelIndex): float
    {
        // CSS Color 4 percentage reference ranges per color function and channel
        if ($channelIndex === 0) {
            return match ($space) {
                'lab', 'lch'     => 100.0,
                'oklab', 'oklch' => 1.0,
                default          => throw new LogicException('Unsupported color space: ' . $space),
            };
        }

        return match ($space) {
            'lab'            => 125.0,
            'lch'            => 150.0,
            'oklab', 'oklch' => 0.4,
            default          => throw new LogicException('Unsupported color space: ' . $space),
        };
    }

    /** @return array{InterpolationColor|ColorParsingStatus|null, ?float} */
    private function parseColorWithPercentage(string $operand): array
    {
        $parts = $this->splitWhitespace($operand);
        if (count($parts) === 1) {
            return [$this->parseColorString($parts[0]), null];
        }

        if (count($parts) !== 2) {
            return [null, null];
        }

        [$color, $weight] = $parts;
        if (str_ends_with($color, '%')) {
            [$color, $weight] = [$weight, $color];
        }

        if (! str_ends_with($weight, '%')) {
            $dynamic = str_contains($weight, '(') || str_contains($color, '(');

            return [$dynamic ? ColorParsingStatus::Deferred : null, null];
        }

        $percentage = $this->parseNumberOrPercentage($weight);
        if ($percentage === null || $percentage < 0.0 || $percentage > 1.0) {
            return [null, null];
        }

        return [$this->parseColorString($color), $percentage];
    }

    private function findLastTopLevelCharacter(string $value, string $delimiter): ?int
    {
        $depth    = 0;
        $position = null;
        $length   = strlen($value);

        for ($i = 0; $i < $length; $i++) {
            $char = $value[$i];

            if ($char === '(') {
                $depth++;

                continue;
            }

            if ($char === ')') {
                $depth--;

                continue;
            }

            if ($char === $delimiter && $depth === 0) {
                $position = $i;
            }
        }

        return $position;
    }

    private function parseColorString(string $color): InterpolationColor|ColorParsingStatus|null
    {
        $lower = strtolower($color);
        if ($lower === 'currentcolor' || $this->isLegacyColorWithNone($lower)) {
            return ColorParsingStatus::Deferred;
        }

        if (str_starts_with($color, '#') || NamedColors::isNamedColor($lower)) {
            $rgb = $this->literalParser->toRgb($color);

            return $rgb === null ? null : new InterpolationColor('srgb', [$rgb->r, $rgb->g, $rgb->b], $rgb->a);
        }

        return $this->parseFunctionalColor($color);
    }

    private function isLegacyColorWithNone(string $value): bool
    {
        if (! str_contains(strtolower($value), 'none') || ! str_contains($value, ',') || ! str_ends_with($value, ')')) {
            return false;
        }

        foreach (['rgb(', 'rgba(', 'hsl(', 'hsla('] as $prefix) {
            if (! str_starts_with($value, $prefix)) {
                continue;
            }

            $inner = substr($value, strlen($prefix), -1);

            return str_contains($inner, ',') && str_contains(strtolower($inner), 'none');
        }

        return false;
    }

    private function encodeHex(RgbColor $rgb): string
    {
        $red   = $this->roundAndClampByte(($rgb->r ?? 0.0) * 255.0);
        $green = $this->roundAndClampByte(($rgb->g ?? 0.0) * 255.0);
        $blue  = $this->roundAndClampByte(($rgb->b ?? 0.0) * 255.0);

        $hex = $this->roundAndClampByte($rgb->a * 255.0) === 255
            ? $this->hexColorEncoder->encodeRgb($red, $green, $blue)
            : $this->hexColorEncoder->encodeRgba(
                $red,
                $green,
                $blue,
                $this->roundAndClampByte($rgb->a * 255.0),
            );

        return $this->hexColorNormalizer->normalize($hex) ?? $hex;
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function splitSlash(string $value): array
    {
        $slashAt = null;
        $length  = strlen($value);

        for ($i = 0; $i < $length; $i++) {
            if ($value[$i] !== '/') {
                continue;
            }

            if ($slashAt !== null) {
                return [null, null];
            }

            $slashAt = $i;
        }

        if ($slashAt === null) {
            return [trim($value), null];
        }

        return [
            trim(substr($value, 0, $slashAt)),
            trim(substr($value, $slashAt + 1)),
        ];
    }

    /**
     * @return list<string>
     */
    private function splitWhitespace(string $value): array
    {
        $items   = [];
        $current = '';
        $depth   = 0;
        $length  = strlen($value);

        for ($i = 0; $i < $length; $i++) {
            $char = $value[$i];

            $depth += match ($char) {
                '('     => 1,
                ')'     => -1,
                default => 0,
            };

            if ($depth === 0 && ctype_space($char)) {
                if ($current !== '') {
                    $items[] = $current;
                    $current = '';
                }

                continue;
            }

            $current .= $char;
        }

        if ($current !== '') {
            $items[] = $current;
        }

        return $items;
    }

    /**
     * @return list<string>
     */
    private function splitCommaSeparated(string $value): array
    {
        $parts = explode(',', $value);

        foreach ($parts as $index => $part) {
            $parts[$index] = trim($part);
        }

        return $parts;
    }

    private function parseRgbChannel(string $token): ?float
    {
        if ($token === '' || strtolower($token) === 'none') {
            return null;
        }

        if (str_ends_with($token, '%')) {
            $number = $this->parseNumeric(substr($token, 0, -1));

            if ($number === null) {
                return null;
            }

            return $this->colorSpaceConverter->clamp($number / 100.0, 1.0);
        }

        $number = $this->parseNumeric($token);

        if ($number === null) {
            return null;
        }

        return $this->colorSpaceConverter->clamp($number / 255.0, 1.0);
    }

    private function parsePercent(string $token): ?float
    {
        return str_ends_with($token, '%') ? $this->parseNumeric(substr($token, 0, -1)) : null;
    }

    private function parseNumberOrPercentage(string $token): ?float
    {
        if ($token === '') {
            return null;
        }

        if (str_ends_with($token, '%')) {
            $number = $this->parseNumeric(substr($token, 0, -1));

            if ($number === null) {
                return null;
            }

            return $number / 100.0;
        }

        return $this->parseNumeric($token);
    }

    private function parseHue(string $token): ?float
    {
        if ($token === '' || strtolower($token) === 'none') {
            return null;
        }

        $lower = strtolower($token);

        if (str_ends_with($lower, 'deg')) {
            return $this->parseNumeric(substr($lower, 0, -3));
        }

        if (str_ends_with($lower, 'turn')) {
            $number = $this->parseNumeric(substr($lower, 0, -4));

            return $number === null ? null : $number * 360.0;
        }

        if (str_ends_with($lower, 'grad')) {
            $number = $this->parseNumeric(substr($lower, 0, -4));

            return $number === null ? null : $number * 0.9;
        }

        if (str_ends_with($lower, 'rad')) {
            $number = $this->parseNumeric(substr($lower, 0, -3));

            return $number === null ? null : $number * (180.0 / M_PI);
        }

        return $this->parseNumeric($lower);
    }

    private function parseNumeric(string $token): ?float
    {
        $token = trim($token);

        if ($token === '' || strtolower($token) === 'none' || ! is_numeric($token)) {
            return null;
        }

        return (float) $token;
    }

    private function roundAndClampByte(float $value): int
    {
        $byte = $this->roundCssByte($value);

        if ($byte < 0) {
            return 0;
        }

        if ($byte > 255) {
            return 255;
        }

        return $byte;
    }

    private function roundCssByte(float $value): int
    {
        if (abs($value - round($value)) < self::ROUND_EPSILON) {
            $value = round($value);
        }

        if (abs(($value * 2.0) - round($value * 2.0)) < self::ROUND_EPSILON) {
            $value += $value >= 0.0 ? self::ROUND_EPSILON : -self::ROUND_EPSILON;
        }

        return (int) round($value);
    }
}
