<?php

namespace App\Support;

use App\Exceptions\BizException;

/**
 * Penghitung rumus yang aman untuk isian pengguna, misalnya "panjang * lebar / 10000 * jika(bahan = 'jati', 2, 1)".
 * Hanya angka, teks, perbandingan, dan fungsi di bawah; tidak pernah menjalankan kode PHP.
 */
class Rumus
{
    protected array $tokens = [];

    protected int $at = 0;

    protected int $depth = 0;

    protected function __construct(protected array $vars) {}

    /** @param array<string, mixed> $vars nama isian (huruf kecil) => nilai */
    public static function hitung(string $rumus, array $vars = []): float|string|bool|null
    {
        $me = new self(array_change_key_case($vars));
        $me->tokens = $me->split($rumus);
        $out = $me->either();
        if ($me->at < count($me->tokens)) {
            $me->fail('ada tulisan berlebih "'.$me->tokens[$me->at][1].'"');
        }

        return $out;
    }

    public static function angka(?string $rumus, array $vars = [], float $kosong = 0): float
    {
        return trim((string) $rumus) === '' ? $kosong : static::number(static::hitung($rumus, $vars));
    }

    public static function benar(?string $rumus, array $vars = [], bool $kosong = true): bool
    {
        return trim((string) $rumus) === '' ? $kosong : static::truth(static::hitung($rumus, $vars));
    }

    /** Periksa rumus saat disimpan. Nama yang tidak dikenal langsung ketahuan. */
    public static function periksa(?string $rumus, array $names): void
    {
        trim((string) $rumus) === '' || static::hitung($rumus, array_fill_keys($names, 1));
    }

    protected function fail(string $why): never
    {
        throw new BizException('Rumus tidak bisa dihitung: '.$why.'.');
    }

    protected function split(string $text): array
    {
        if (mb_strlen($text) > 2000) {
            $this->fail('terlalu panjang');
        }
        $out = [];
        for ($i = 0, $n = strlen($text); $i < $n;) {
            if (preg_match('/\G\s+/', $text, $m, 0, $i)) {
                $i += strlen($m[0]);

                continue;
            }
            foreach (['num' => '\d+(?:\.\d+)?', 'str' => "'[^']*'|\"[^\"]*\"", 'name' => '[A-Za-z_][A-Za-z0-9_]*', 'op' => '<>|!=|<=|>=|==|[-+*\/%^()=<>,;]'] as $kind => $re) {
                if (preg_match('/\G(?:'.$re.')/', $text, $m, 0, $i)) {
                    $out[] = [$kind, $m[0]];
                    $i += strlen($m[0]);

                    continue 2;
                }
            }
            $this->fail('tanda "'.mb_substr(substr($text, $i), 0, 1).'" tidak dikenal');
        }

        return $out ?: $this->fail('masih kosong');
    }

    protected function peek(string ...$want): ?string
    {
        $t = $this->tokens[$this->at] ?? null;

        return $t && $t[0] !== 'str' && in_array(strtolower($t[1]), $want, true) ? strtolower($t[1]) : null;
    }

    protected function take(string ...$want): ?string
    {
        $t = $this->peek(...$want);
        $t !== null && $this->at++;

        return $t;
    }

    protected static function number(mixed $v): float
    {
        return is_bool($v) ? (float) $v : (is_numeric($v) ? (float) $v : 0.0);
    }

    protected static function truth(mixed $v): bool
    {
        return is_string($v) && ! is_numeric($v) ? $v !== '' : static::number($v) != 0;
    }

    protected function either(): mixed
    {
        if (++$this->depth > 60) {
            $this->fail('terlalu rumit');
        }
        $v = $this->both();
        while ($this->take('atau', 'or')) {
            $r = $this->both();
            $v = static::truth($v) || static::truth($r);
        }
        $this->depth--;

        return $v;
    }

    protected function both(): mixed
    {
        $v = $this->negate();
        while ($this->take('dan', 'and')) {
            $r = $this->negate();
            $v = static::truth($v) && static::truth($r);
        }

        return $v;
    }

    protected function negate(): mixed
    {
        if ($this->take('bukan', 'not')) {
            if (++$this->depth > 60) {
                $this->fail('terlalu rumit');
            }
            $v = ! static::truth($this->negate());
            $this->depth--;

            return $v;
        }

        return $this->compare();
    }

    protected function compare(): mixed
    {
        $a = $this->sum();
        if ($op = $this->take('=', '==', '!=', '<>', '<', '>', '<=', '>=')) {
            $b = $this->sum();
            $order = is_string($a) && ! is_numeric($a) || is_string($b) && ! is_numeric($b)
                ? strcasecmp((string) $a, (string) $b) <=> 0
                : (abs(static::number($a) - static::number($b)) < 1e-9 ? 0 : static::number($a) <=> static::number($b));

            return match ($op) {
                '=', '==' => $order === 0,
                '!=', '<>' => $order !== 0,
                '<' => $order < 0,
                '>' => $order > 0,
                '<=' => $order <= 0,
                default => $order >= 0,
            };
        }

        return $a;
    }

    protected function sum(): mixed
    {
        $v = $this->product();
        while ($op = $this->take('+', '-')) {
            $r = $this->product();
            $v = $op === '+' ? static::number($v) + static::number($r) : static::number($v) - static::number($r);
        }

        return $v;
    }

    protected function product(): mixed
    {
        $v = $this->power();
        while ($op = $this->take('*', '/', '%')) {
            $r = static::number($this->power());
            if ($op !== '*' && $r == 0) {
                $this->fail('ada pembagian dengan nol');
            }
            $v = match ($op) {
                '*' => static::number($v) * $r,
                '/' => static::number($v) / $r,
                default => fmod(static::number($v), $r),
            };
        }

        return $v;
    }

    protected function power(): mixed
    {
        $v = $this->unary();
        if ($this->take('^')) {
            $v = static::number($v) ** static::number($this->unary());
            is_finite($v) || $this->fail('hasilnya terlalu besar');
        }

        return $v;
    }

    protected function unary(): mixed
    {
        if ($this->take('-')) {
            if (++$this->depth > 60) {
                $this->fail('terlalu rumit');
            }
            $v = -static::number($this->unary());
            $this->depth--;

            return $v;
        }

        return $this->value();
    }

    protected function value(): mixed
    {
        [$kind, $text] = $this->tokens[$this->at++] ?? $this->fail('belum selesai ditulis');
        if ($kind === 'num') {
            return (float) $text;
        }
        if ($kind === 'str') {
            return substr($text, 1, -1);
        }
        if ($text === '(') {
            $v = $this->either();
            $this->take(')') ?? $this->fail('kurung belum ditutup');

            return $v;
        }
        if ($kind !== 'name') {
            $this->fail('tanda "'.$text.'" di tempat yang salah');
        }
        $name = strtolower($text);
        if ($this->take('(')) {
            $args = [];
            if (! $this->take(')')) {
                do {
                    $args[] = $this->either();
                } while ($this->take(',', ';'));
                $this->take(')') ?? $this->fail('kurung belum ditutup');
            }

            return $this->call($name, $args);
        }
        if (in_array($name, ['ya', 'benar', 'true'], true) && ! array_key_exists($name, $this->vars)) {
            return true;
        }
        if (in_array($name, ['tidak', 'salah', 'false'], true) && ! array_key_exists($name, $this->vars)) {
            return false;
        }

        return array_key_exists($name, $this->vars) ? $this->vars[$name] : $this->fail('"'.$text.'" tidak dikenal');
    }

    protected function call(string $name, array $a): mixed
    {
        $n = array_map(fn ($v) => static::number($v), $a);
        $count = fn (int $min, int $max) => count($a) >= $min && count($a) <= $max || $this->fail("isian fungsi $name kurang atau berlebih");
        switch ($name) {
            case 'jika': case 'if':
                $count(2, 3);

                return static::truth($a[0]) ? $a[1] : ($a[2] ?? 0.0);
            case 'min': case 'maks': case 'max': case 'jumlah': case 'rata':
                $count(1, 50);

                return match ($name) {
                    'min' => min($n), 'jumlah' => array_sum($n), 'rata' => array_sum($n) / count($n), default => max($n),
                };
            case 'bulat': case 'round':
                $count(1, 2);

                return round($n[0], (int) max(-6, min(6, $n[1] ?? 0)));
            case 'naik': case 'ceil':
                $count(1, 1);

                return (float) ceil(round($n[0], 9));
            case 'turun': case 'floor':
                $count(1, 1);

                return (float) floor(round($n[0], 9));
            case 'abs':
                $count(1, 1);

                return abs($n[0]);
        }
        $this->fail("fungsi $name tidak dikenal");
    }
}
