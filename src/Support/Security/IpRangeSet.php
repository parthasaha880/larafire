<?php

namespace Larafire\Support\Security;

use Symfony\Component\HttpFoundation\IpUtils;

/**
 * A set of IPs and CIDR ranges (IPv4 and IPv6) that answers "is this IP in it?" quickly, also for
 * threat feeds with tens of thousands of entries: IPv4 ranges are merged into sorted integer
 * intervals and searched by halving.
 */
final class IpRangeSet
{
    /** @var array<string, true> exact addresses */
    private array $exact = [];

    /** @var list<array{0: int, 1: int}> merged IPv4 intervals, sorted */
    private array $v4 = [];

    /** @var list<string> IPv6 CIDR ranges */
    private array $v6 = [];

    /**
     * @param  iterable<string>  $entries  IPs or CIDR ranges; anything else is skipped.
     */
    public static function fromList(iterable $entries): self
    {
        $set = new self;
        $ranges = [];

        foreach ($entries as $entry) {
            $entry = trim((string) $entry);

            if ($entry === '') {
                continue;
            }

            if (! str_contains($entry, '/')) {
                if (filter_var($entry, FILTER_VALIDATE_IP)) {
                    $set->exact[self::normalize($entry)] = true;
                }

                continue;
            }

            [$address, $bits] = explode('/', $entry, 2);

            if (! ctype_digit($bits)) {
                continue;
            }

            $bits = (int) $bits;

            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && $bits <= 32) {
                $start = ip2long($address) & ($bits === 0 ? 0 : (~0 << (32 - $bits)) & 0xFFFFFFFF);
                $ranges[] = [$start, $start + (2 ** (32 - $bits)) - 1];
            } elseif (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) && $bits <= 128) {
                $set->v6[] = $entry;
            }
        }

        usort($ranges, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        foreach ($ranges as $range) {
            $last = count($set->v4) - 1;

            if ($last >= 0 && $range[0] <= $set->v4[$last][1] + 1) {
                $set->v4[$last][1] = max($set->v4[$last][1], $range[1]);
            } else {
                $set->v4[] = $range;
            }
        }

        return $set;
    }

    /**
     * Rebuild a set from toArray().
     *
     * @param  array{exact?: list<string>, v4?: list<array{0: int, 1: int}>, v6?: list<string>}  $data
     */
    public static function fromArray(array $data): self
    {
        $set = new self;
        $set->exact = array_fill_keys((array) ($data['exact'] ?? []), true);
        $set->v4 = array_values((array) ($data['v4'] ?? []));
        $set->v6 = array_values((array) ($data['v6'] ?? []));

        return $set;
    }

    /**
     * @return array{exact: list<string>, v4: list<array{0: int, 1: int}>, v6: list<string>}
     */
    public function toArray(): array
    {
        return ['exact' => array_keys($this->exact), 'v4' => $this->v4, 'v6' => $this->v6];
    }

    public function contains(?string $ip): bool
    {
        if ($ip === null || $ip === '' || ! filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }

        if (isset($this->exact[self::normalize($ip)])) {
            return true;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $long = ip2long($ip);
            $low = 0;
            $high = count($this->v4) - 1;

            while ($low <= $high) {
                $mid = intdiv($low + $high, 2);

                if ($long < $this->v4[$mid][0]) {
                    $high = $mid - 1;
                } elseif ($long > $this->v4[$mid][1]) {
                    $low = $mid + 1;
                } else {
                    return true;
                }
            }

            return false;
        }

        return $this->v6 !== [] && IpUtils::checkIp($ip, $this->v6);
    }

    public function count(): int
    {
        return count($this->exact) + count($this->v4) + count($this->v6);
    }

    /**
     * Whether a list entry is a CIDR range rather than one address.
     */
    public static function isRange(string $entry): bool
    {
        if (! str_contains($entry, '/')) {
            return false;
        }

        [$address, $bits] = explode('/', $entry, 2);

        if (! ctype_digit($bits) || ! filter_var($address, FILTER_VALIDATE_IP)) {
            return false;
        }

        return (int) $bits <= (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? 32 : 128);
    }

    /**
     * An IP or CIDR range, as list entries accept it.
     */
    public static function isIpOrRange(string $entry): bool
    {
        return filter_var($entry, FILTER_VALIDATE_IP) !== false || self::isRange($entry);
    }

    private static function normalize(string $ip): string
    {
        $packed = @inet_pton($ip);

        return $packed === false ? strtolower($ip) : (string) inet_ntop($packed);
    }
}
