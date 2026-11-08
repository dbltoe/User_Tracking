<?php
/**
 * User Tracking -- country lookup from a MaxMind DB (.mmdb) file.
 *
 * Reads the format MaxMind publishes at https://maxmind.github.io/MaxMind-DB/
 * and that free country databases use: DB-IP "IP to Country Lite" (CC BY 4.0,
 * no account needed) and MaxMind GeoLite2-Country (free account). Written for
 * this plugin under the GPL; MaxMind's own reader is Apache-2.0, which can't be
 * combined with GPL v2 code, and the old GeoIP.dat/geoip.inc pair it replaces
 * stopped being updated in 2019 and never knew IPv6.
 *
 * Read-only, admin side only: the storefront never opens the file. The whole
 * file is read once per request (a country database is 5-10 MB).
 *
 * @package  UserTracking
 * @license  GNU General Public License v2.0 (https://www.gnu.org/licenses/old-licenses/gpl-2.0.html)
 */

class UserTrackingGeo
{
    private const METADATA_MARKER = "\xAB\xCD\xEFMaxMind.com";

    /** @var string */
    private $data = '';
    /** @var int */
    private $nodeCount = 0;
    /** @var int */
    private $recordSize = 0;
    /** @var int */
    private $ipVersion = 0;
    /** @var int */
    private $treeSize = 0;
    /** @var int */
    private $dataStart = 0;
    /** @var int */
    private $ipv4Start = 0;
    /** @var array */
    private $metadata = [];
    /** @var string */
    private $error = '';
    /** @var array lookups already made this request */
    private $cache = [];

    public function __construct(string $file)
    {
        if ($file === '' || !is_file($file) || !is_readable($file)) {
            $this->error = 'missing';
            return;
        }
        $data = @file_get_contents($file);
        if (!is_string($data) || $data === '') {
            $this->error = 'unreadable';
            return;
        }
        $this->data = $data;
        try {
            $this->readMetadata();
        } catch (\Throwable $e) {
            $this->data = '';
            $this->error = 'invalid';
        }
    }

    public function ok(): bool
    {
        return $this->error === '';
    }

    /** '' when the file loaded; else missing, unreadable or invalid. */
    public function error(): string
    {
        return $this->error;
    }

    public function metadata(): array
    {
        return $this->metadata;
    }

    /**
     * The country for an address: ['iso' => 'US', 'name' => 'United States'],
     * or null when the file has no record for it (private and reserved ranges,
     * an empty or malformed address, or no usable file).
     */
    public function country(string $ip, string $language = 'en'): ?array
    {
        if (!$this->ok()) {
            return null;
        }
        $cacheKey = $ip . '|' . $language;
        if (array_key_exists($cacheKey, $this->cache)) {
            return $this->cache[$cacheKey];
        }
        $result = null;
        try {
            $record = $this->lookup($ip);
            if (is_array($record)) {
                $country = $record['country'] ?? ($record['registered_country'] ?? null);
                if (is_array($country) && isset($country['iso_code']) && is_string($country['iso_code'])) {
                    $names = (isset($country['names']) && is_array($country['names'])) ? $country['names'] : [];
                    $name = $names[$language] ?? ($names['en'] ?? $country['iso_code']);
                    $result = ['iso' => strtoupper($country['iso_code']), 'name' => (string)$name];
                }
            }
        } catch (\Throwable $e) {
            $result = null;
        }
        return $this->cache[$cacheKey] = $result;
    }

    /**
     * The raw record for an address, or null.
     *
     * @return mixed
     */
    public function lookup(string $ip)
    {
        $packed = @inet_pton(trim($ip));
        if ($packed === false) {
            return null;
        }
        $bitCount = strlen($packed) * 8;
        if ($bitCount === 128 && $this->ipVersion === 4) {
            return null;
        }
        $node = ($bitCount === 32 && $this->ipVersion === 6) ? $this->ipv4Start : 0;
        for ($i = 0; $i < $bitCount && $node < $this->nodeCount; $i++) {
            $bit = (ord($packed[$i >> 3]) >> (7 - ($i & 7))) & 1;
            $node = $this->readRecord($node, $bit);
        }
        if ($node === $this->nodeCount) {
            return null;
        }
        if ($node < $this->nodeCount) {
            throw new \RuntimeException('search tree ended inside the tree');
        }
        $offset = $this->dataStart + ($node - $this->nodeCount) - 16;
        if ($offset < $this->dataStart || $offset >= strlen($this->data)) {
            throw new \RuntimeException('data pointer out of range');
        }
        return $this->decode($offset, $this->dataStart)[0];
    }

    /* ------------------------------------------------------------- */

    private function readMetadata(): void
    {
        $start = strrpos($this->data, self::METADATA_MARKER);
        if ($start === false) {
            throw new \RuntimeException('no metadata');
        }
        $metaStart = $start + strlen(self::METADATA_MARKER);
        $meta = $this->decode($metaStart, $metaStart)[0];
        if (!is_array($meta) || !isset($meta['node_count'], $meta['record_size'], $meta['ip_version'])) {
            throw new \RuntimeException('incomplete metadata');
        }
        $this->metadata = $meta;
        $this->nodeCount = (int)$meta['node_count'];
        $this->recordSize = (int)$meta['record_size'];
        $this->ipVersion = (int)$meta['ip_version'];
        if (!in_array($this->recordSize, [24, 28, 32], true) || !in_array($this->ipVersion, [4, 6], true) || $this->nodeCount <= 0) {
            throw new \RuntimeException('unsupported tree');
        }
        $this->treeSize = intdiv($this->recordSize * 2, 8) * $this->nodeCount;
        $this->dataStart = $this->treeSize + 16;
        if ($this->dataStart > $start) {
            throw new \RuntimeException('tree larger than file');
        }

        // IPv4 addresses in an IPv6 tree live under ::/96, 96 zero bits down.
        $node = 0;
        if ($this->ipVersion === 6) {
            for ($i = 0; $i < 96 && $node < $this->nodeCount; $i++) {
                $node = $this->readRecord($node, 0);
            }
        }
        $this->ipv4Start = $node;
    }

    private function readRecord(int $node, int $index): int
    {
        $bytes = intdiv($this->recordSize * 2, 8);
        $base = $node * $bytes;
        switch ($this->recordSize) {
            case 24:
                $b = substr($this->data, $base + $index * 3, 3);
                return (ord($b[0]) << 16) | (ord($b[1]) << 8) | ord($b[2]);
            case 28:
                $b = substr($this->data, $base, 7);
                if ($index === 0) {
                    return ((ord($b[3]) & 0xF0) << 20) | (ord($b[0]) << 16) | (ord($b[1]) << 8) | ord($b[2]);
                }
                return ((ord($b[3]) & 0x0F) << 24) | (ord($b[4]) << 16) | (ord($b[5]) << 8) | ord($b[6]);
            default:
                $b = substr($this->data, $base + $index * 4, 4);
                return (ord($b[0]) << 24) | (ord($b[1]) << 16) | (ord($b[2]) << 8) | ord($b[3]);
        }
    }

    /**
     * Decode one value at $offset.
     *
     * @return array [value, offset just past it]
     */
    private function decode(int $offset, int $pointerBase, int $depth = 0): array
    {
        if ($depth > 32) {
            throw new \RuntimeException('nesting too deep');
        }
        $ctrl = $this->byte($offset++);
        $type = $ctrl >> 5;

        if ($type === 1) {
            $size = ($ctrl >> 3) & 0x3;
            $low = $ctrl & 0x7;
            switch ($size) {
                case 0:
                    $pointer = ($low << 8) | $this->byte($offset);
                    $offset += 1;
                    break;
                case 1:
                    $pointer = (($low << 16) | $this->uint($offset, 2)) + 2048;
                    $offset += 2;
                    break;
                case 2:
                    $pointer = (($low << 24) | $this->uint($offset, 3)) + 526336;
                    $offset += 3;
                    break;
                default:
                    $pointer = $this->uint($offset, 4);
                    $offset += 4;
                    break;
            }
            $value = $this->decode($pointerBase + $pointer, $pointerBase, $depth + 1)[0];
            return [$value, $offset];
        }

        if ($type === 0) {
            $type = 7 + $this->byte($offset++);
        }

        $size = $ctrl & 0x1F;
        if ($size >= 29) {
            if ($size === 29) {
                $size = 29 + $this->byte($offset);
                $offset += 1;
            } elseif ($size === 30) {
                $size = 285 + $this->uint($offset, 2);
                $offset += 2;
            } else {
                $size = 65821 + $this->uint($offset, 3);
                $offset += 3;
            }
        }

        switch ($type) {
            case 2: // UTF-8 string
            case 4: // bytes
                return [(string)substr($this->data, $offset, $size), $offset + $size];
            case 3: // double
                $this->need($offset, 8);
                $v = unpack('E', substr($this->data, $offset, 8));
                return [$v[1], $offset + 8];
            case 15: // float
                $this->need($offset, 4);
                $v = unpack('G', substr($this->data, $offset, 4));
                return [$v[1], $offset + 4];
            case 5: // uint16
            case 6: // uint32
            case 9: // uint64
            case 10: // uint128
                return [$this->uint($offset, $size), $offset + $size];
            case 8: // int32
                $v = $this->uint($offset, $size);
                if ($size === 4 && $v >= 0x80000000) {
                    $v -= 0x100000000;
                }
                return [$v, $offset + $size];
            case 7: // map
                $map = [];
                for ($i = 0; $i < $size; $i++) {
                    [$key, $offset] = $this->decode($offset, $pointerBase, $depth + 1);
                    [$value, $offset] = $this->decode($offset, $pointerBase, $depth + 1);
                    $map[(string)$key] = $value;
                }
                return [$map, $offset];
            case 11: // array
                $list = [];
                for ($i = 0; $i < $size; $i++) {
                    [$value, $offset] = $this->decode($offset, $pointerBase, $depth + 1);
                    $list[] = $value;
                }
                return [$list, $offset];
            case 14: // boolean: the size is the value
                return [$size !== 0, $offset];
            default:
                throw new \RuntimeException('unknown data type ' . $type);
        }
    }

    private function byte(int $offset): int
    {
        $this->need($offset, 1);
        return ord($this->data[$offset]);
    }

    /**
     * Big-endian unsigned integer of $len bytes. Past PHP_INT_MAX (a uint64
     * or uint128 that nothing here reads) it degrades to a float.
     *
     * @return int|float
     */
    private function uint(int $offset, int $len)
    {
        if ($len === 0) {
            return 0;
        }
        $this->need($offset, $len);
        $v = 0;
        for ($i = 0; $i < $len; $i++) {
            $v = $v * 256 + ord($this->data[$offset + $i]);
        }
        return $v;
    }

    private function need(int $offset, int $len): void
    {
        if ($offset < 0 || $offset + $len > strlen($this->data)) {
            throw new \RuntimeException('read past end of file');
        }
    }
}
