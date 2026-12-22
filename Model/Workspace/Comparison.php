<?php
declare(strict_types=1);

namespace Del001\TranslationManager\Model\Workspace;

/**
 * Read-only A/B comparison. Reuses Catalog::value() and the V0.3.4 snapshot lifecycle.
 * Neither a second translation resolver nor an indexing trigger.
 */
class Comparison
{
    private const TOKEN_PATTERN = '/^[a-f0-9]{32}$/D';
    private const HASH_PATTERN = '/^[a-f0-9]{64}$/D';
    private const AXES = ['value', 'definition', 'presence', 'provenance'];

    public function __construct(private Catalog $catalog, private Reading $reading) {}

    /** Prepare the two Store Views one after another. No implicit indexing/direct fallback. */
    public function prepare(array $request, int $user): array
    {
        if (count($request) !== 2 || !isset($request['a'], $request['b']) || !is_array($request['a']) || !is_array($request['b'])) {
            throw new \InvalidArgumentException('Choose two explicit A/B Store Views.');
        }
        $aRequest = $this->selection($request['a']);
        $bRequest = $this->selection($request['b']);
        $sides = [];
        foreach (['a' => $aRequest, 'b' => $bRequest] as $side => $selection) {
            $result = $this->reading->open($selection, $user);
            if (!is_string($result['token'] ?? null) || !preg_match(self::TOKEN_PATTERN, $result['token'])) {
                throw new \DomainException('Index '.$side.' indisponible. Indexez explicitement ce contexte ou choisissez Direct.');
            }
            $catalog = $this->catalog->read($result['token'], $user);
            $this->catalog->validate($catalog);
            $context = $this->context($catalog, $selection);
            $sides[$side] = [
                'token' => $result['token'],
                'selection' => $selection,
                'scope_hash' => $context['hash'],
                'scope' => $context['scope'],
                'read_mode' => $result['read_mode'] ?? $catalog['read_mode'] ?? $selection['mode'],
                'generation' => $context['generation'],
                'override_digest' => $this->overrideDigest($this->catalog->overrides($catalog)),
            ];
        }
        $token = $this->catalog->put([
            'type' => 'compare-session',
            'contract_version' => '0.4.0-lotA',
            'catalog_tokens' => [$sides['a']['token'], $sides['b']['token']],
            'a' => $sides['a'],
            'b' => $sides['b'],
        ], $user);
        return [
            'token' => $token,
            'a' => $this->publicSide($sides['a']),
            'b' => $this->publicSide($sides['b']),
            'expires_in' => SnapshotLifecycle::TTL,
            'warnings' => $sides['a']['scope']['locale'] === $sides['b']['scope']['locale'] ? [] :
                ['Locales différentes : une différence textuelle ne prouve pas une erreur de traduction.'],
        ];
    }

    /** A and B are validated independently on every request, including override revisions. */
    private function load(string $token, int $user): array
    {
        if (!preg_match(self::TOKEN_PATTERN, $token)) {
            throw new \InvalidArgumentException('Invalid comparison token.');
        }
        $session = $this->catalog->read($token, $user);
        if (($session['type'] ?? '') !== 'compare-session' || ($session['contract_version'] ?? '') !== '0.4.0-lotA') {
            throw new \InvalidArgumentException('Invalid comparison workspace.');
        }
        $sides = [];
        foreach (['a', 'b'] as $side) {
            $binding = $session[$side] ?? null;
            if (!is_array($binding) || !is_string($binding['token'] ?? null) || !preg_match(self::TOKEN_PATTERN, $binding['token'])) {
                throw new \InvalidArgumentException('Invalid comparison reference.');
            }
            try {
                $data = $this->catalog->read($binding['token'], $user);
                $this->catalog->validate($data);
                $context = $this->context($data, $binding['selection']);
                $overrides = $this->catalog->overrides($data);
                if ($context['hash'] !== $binding['scope_hash'] || $context['scope'] !== $binding['scope'] ||
                    $context['generation'] !== $binding['generation'] || $this->overrideDigest($overrides) !== $binding['override_digest']) {
                    throw new \DomainException('Comparison context changed.');
                }
            } catch (\InvalidArgumentException|\DomainException $e) {
                throw new \DomainException('Comparaison périmée côté '.strtoupper($side).'. Préparez-la à nouveau.', 0, $e);
            }
            $sides[$side] = ['data' => $data, 'binding' => $binding, 'context' => $context,
                'overrides' => $overrides];
        }
        return $sides;
    }

    public function page(string $token, int $user, array $query): array
    {
        $options = $this->query($query);
        $sides = $this->load($token, $user);
        $rows = $this->collect($sides);
        $counts = array_fill_keys(self::AXES, 0);
        $filtered = [];
        foreach ($rows as $row) {
            foreach (self::AXES as $axis) { $counts[$axis] += (int)$row['differences'][$axis]; }
            if ($this->matches($row, $options)) { $filtered[] = $row; }
        }
        $direction = $options['direction'] === 'DESC' ? -1 : 1;
        $field = $options['sort'];
        usort($filtered, static function (array $a, array $b) use ($field, $direction): int {
            $get = static fn(array $row): string => match ($field) {
                'value_a' => (string)($row['a']['effective_value'] ?? ''),
                'value_b' => (string)($row['b']['effective_value'] ?? ''),
                'difference' => implode('', array_map(static fn($v) => $v ? '1' : '0', $row['differences'])),
                default => $row['phrase'],
            };
            return $direction * (strcmp($get($a), $get($b)) ?: strcmp($a['key_hash'], $b['key_hash']));
        });
        $total = count($filtered);
        $this->recheckOverrides($sides);
        $offset = ($options['page'] - 1) * $options['size'];
        return [
            'items' => array_map(static function (array $item): array {
                unset($item['a']['_definition_signature'], $item['a']['_provenance_signature'], $item['a']['_source_text'],
                    $item['b']['_definition_signature'], $item['b']['_provenance_signature'], $item['b']['_source_text']);
                return $item;
            }, array_slice($filtered, $offset, $options['size'])),
            'total' => $total,
            'unfiltered_total' => count($rows),
            'counts' => $counts,
            'page' => $options['page'],
            'size' => $options['size'],
            'a' => $this->publicSide($sides['a']['binding']),
            'b' => $this->publicSide($sides['b']['binding']),
        ];
    }

    public function detail(string $token, int $user, string $hash, string $phrase): array
    {
        if (!preg_match(self::HASH_PATTERN, $hash) || strlen($phrase) > 4096) {
            throw new \InvalidArgumentException('Invalid comparison key.');
        }
        $sides = $this->load($token, $user);
        $row = $this->collect($this->only($sides, $hash))[$hash] ?? null;
        if (!$row || $row['phrase'] !== $phrase) {
            throw new \InvalidArgumentException('Comparison key and phrase do not match.');
        }
        foreach (['a', 'b'] as $side) {
            $scope = $sides[$side]['context'];
            $catalog = $sides[$side]['data'];
            $native = $catalog['contexts'][$scope['hash']]['rows'][$hash] ?? null;
            $over = $sides[$side]['overrides'][$scope['hash']][$hash] ?? null;
            unset($row[$side]['_definition_signature'], $row[$side]['_provenance_signature'], $row[$side]['_source_text']);
            $row[$side]['native_php'] = $native['native_value'] ?? null;
            $row[$side]['native_js'] = $native['native_js_value'] ?? null;
            $row[$side]['js_available'] = (bool)($native['js_deployed'] ?? false);
            $row[$side]['override_active'] = $over !== null && !(int)$over['is_deleted'];
            $row[$side]['override_revision'] = $over['revision'] ?? null;
            $row[$side]['sources'] = $native ? $this->catalog->sources($catalog, $native) : [];
            $row[$side]['source_explanation'] = 'Sources observées ; priorité effective uniquement si indiquée par la collecte.';
        }
        $this->recheckOverrides($sides);
        return $row;
    }

    /** Optimistic guard: concurrent edits during rendering cannot silently mix page states. */
    private function recheckOverrides(array $sides): void
    {
        foreach (['a', 'b'] as $side) {
            if ($this->overrideDigest($this->catalog->overrides($sides[$side]['data'])) !==
                $sides[$side]['binding']['override_digest']) {
                throw new \DomainException('Comparaison périmée côté '.strtoupper($side).'. Une surcharge a changé.');
            }
        }
    }

    private function selection(array $p): array
    {
        $valid = ['website_id', 'store_id', 'mode', 'controller_module', 'index_module'];
        if (array_diff(array_keys($p), $valid) || !is_int($p['website_id'] ?? null) || ($p['website_id'] ?? 0) < 1 ||
            !is_int($p['store_id'] ?? null) || ($p['store_id'] ?? 0) < 1 ||
            !in_array($p['mode'] ?? null, ['direct', 'indexed'], true)) {
            throw new \InvalidArgumentException('Website, Store View et mode Direct/Index explicites sont obligatoires.');
        }
        foreach (['controller_module', 'index_module'] as $key) {
            if (isset($p[$key]) && (!is_string($p[$key]) || strlen($p[$key]) > 120)) {
                throw new \InvalidArgumentException('Invalid comparison module filter.');
            }
        }
        return [
            'website_id' => $p['website_id'], 'store_id' => $p['store_id'],
            'area' => 'frontend', 'mode' => $p['mode'],
            'controller_module' => trim($p['controller_module'] ?? ''),
            'index_module' => trim($p['index_module'] ?? ''),
            'forced_locales' => [],
        ];
    }

    private function context(array $data, array $selection): array
    {
        if (count($data['contexts'] ?? []) !== 1 || (int)($data['meta']['website_id'] ?? 0) !== $selection['website_id'] ||
            (int)($data['meta']['store_id'] ?? 0) !== $selection['store_id'] || ($data['meta']['area'] ?? '') !== 'frontend') {
            throw new \DomainException('Comparison requires exactly one frontend Store View per side.');
        }
        $hash = array_key_first($data['contexts']);
        $context = $data['contexts'][$hash];
        if ((int)($context['scope']['store_id'] ?? 0) !== $selection['store_id']) {
            throw new \DomainException('Store View mismatch in prepared catalogue.');
        }
        return ['hash' => $hash, 'scope' => $context['scope'],
            'generation' => $context['generation'] ?? null];
    }

    /** Stable JSON digest: DB rows may arrive in a different fetch order. */
    private function overrideDigest(array $maps): string
    {
        ksort($maps, SORT_STRING);
        foreach ($maps as &$map) {
            ksort($map, SORT_STRING);
            foreach ($map as &$row) { ksort($row, SORT_STRING); }
            unset($row);
        }
        unset($map);
        return hash('sha256', json_encode($maps, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    private function publicSide(array $binding): array
    {
        return ['scope' => $binding['scope'], 'read_mode' => $binding['read_mode'],
            'generation' => $binding['generation'], 'website_id' => $binding['selection']['website_id'],
            'store_id' => $binding['selection']['store_id']];
    }

    /** Same sides reduced to one key, so a detail does not rebuild the whole union. */
    private function only(array $sides, string $hash): array
    {
        foreach ($sides as &$side) {
            $scope = $side['context']['hash'];
            $side['data']['contexts'][$scope]['rows'] = array_intersect_key($side['data']['contexts'][$scope]['rows'], [$hash => true]);
            $side['overrides'][$scope] = array_intersect_key($side['overrides'][$scope] ?? [], [$hash => true]);
        }
        return $sides;
    }

    /** Build an A/B union. Hash collisions with differing phrases are hard failures. */
    private function collect(array $sides): array
    {
        $maps = []; $union = [];
        foreach (['a', 'b'] as $side) {
            $data = $sides[$side]['data'];
            $scope = $sides[$side]['context'];
            $entries = $this->catalog->entries($data, [
                'locale' => $scope['scope']['locale'], 'reference' => (int)$scope['scope']['store_id'], 'filters' => [],
            ], $sides[$side]['overrides']);
            $maps[$side] = [];
            foreach ($entries as $entry) {
                $hash = $entry['key_hash'];
                if (!is_string($hash) || !preg_match(self::HASH_PATTERN, $hash) || !is_string($entry['phrase'])) {
                    throw new \DomainException('Invalid comparison catalogue key.');
                }
                if (isset($union[$hash]) && $union[$hash] !== $entry['phrase']) {
                    throw new \DomainException('Hash collision: different source phrases cannot be compared.');
                }
                $union[$hash] = $entry['phrase'];
                $maps[$side][$hash] = $entry;
            }
        }
        $out = [];
        foreach ($union as $hash => $phrase) {
            $a = $this->side($sides['a'], $maps['a'][$hash] ?? null, $hash);
            $b = $this->side($sides['b'], $maps['b'][$hash] ?? null, $hash);
            $both = $a['inventory_present'] && $b['inventory_present'];
            $out[$hash] = [
                'key_hash' => $hash, 'phrase' => $phrase, 'a' => $a, 'b' => $b,
                'differences' => [
                    'value' => $both && $a['effective_value'] !== $b['effective_value'],
                    'definition' => $a['_definition_signature'] !== $b['_definition_signature'],
                    'presence' => $a['inventory_present'] !== $b['inventory_present'],
                    'provenance' => $a['_provenance_signature'] !== $b['_provenance_signature'],
                ],
                'details_available' => true,
            ];
        }
        return $out;
    }

    private function side(array $side, ?array $entry, string $key): array
    {
        $context = $side['context'];
        $hash = $context['hash'];
        $row = $side['data']['contexts'][$hash]['rows'][$key] ?? null;
        $override = $side['overrides'][$hash][$key] ?? null;
        $active = $override !== null && !(int)$override['is_deleted'];
        $sources = $row ? $this->catalog->sources($side['data'], $row) : [];
        $value = $entry['effective'] ?? null;
        $definition = [
            'present' => (bool)($row['has_definition'] ?? false),
            'native_php' => $row['native_value'] ?? null,
            'native_js' => $row['native_js_value'] ?? null,
            'js_deployed' => (bool)($row['js_deployed'] ?? false),
            'override_active' => $active,
            'override_value' => $active ? $override['value'] : null,
            'source_definitions' => array_map(static fn($s) => [
                'value' => $s['value'] ?? null, 'order' => $s['order'] ?? null,
                'effective' => (bool)($s['effective'] ?? false),
            ], $sources),
        ];
        $origin = array_map(static fn($s) => [
            'path' => $s['path'] ?? null, 'stage' => $s['stage'] ?? null,
            'category' => $s['category'] ?? null, 'module' => $s['module'] ?? null,
            'effective' => $s['effective'] ?? null,
        ], $sources);
        return [
            'inventory_present' => $row !== null,
            'has_definition' => $active || (bool)($row['has_definition'] ?? false),
            'effective_value' => $value,
            'override_active' => $active,
            'kind' => $entry['kind'] ?? ($row['kind'] ?? 'absent'),
            'status' => $entry['status'] ?? 'absent',
            'primary_source' => $entry['primary_source'] ?? null,
            'provenance_note' => 'Source observée ; la source gagnante n’est pas déduite sans preuve.',
            '_source_text' => implode(' ', array_map(static fn($s) => implode(' ', [
                (string)($s['path'] ?? ''), (string)($s['stage'] ?? ''),
                (string)($s['category'] ?? ''), (string)($s['module'] ?? ''),
            ]), $sources)).' '.(string)($entry['primary_source'] ?? ''),
            '_definition_signature' => hash('sha256', json_encode($definition, JSON_THROW_ON_ERROR)),
            '_provenance_signature' => hash('sha256', json_encode([$origin, $active], JSON_THROW_ON_ERROR)),
        ];
    }

    private function query(array $query): array
    {
        $allowed = ['page', 'size', 'sort', 'direction', 'filters'];
        if (array_diff(array_keys($query), $allowed)) {
            throw new \InvalidArgumentException('Unknown comparison query option.');
        }
        $page = $query['page'] ?? 1; $size = $query['size'] ?? 50;
        if (!is_int($page) || $page < 1 || $page > 100000 || !is_int($size) || $size < 1 || $size > 200) {
            throw new \InvalidArgumentException('Invalid comparison pagination.');
        }
        $sort = $query['sort'] ?? 'phrase';
        $direction = $query['direction'] ?? 'ASC';
        if (!in_array($sort, ['phrase', 'value_a', 'value_b', 'difference'], true) || !in_array($direction, ['ASC', 'DESC'], true)) {
            throw new \InvalidArgumentException('Invalid comparison sorting.');
        }
        $filters = $query['filters'] ?? [];
        if (!is_array($filters) || array_diff(array_keys($filters), ['axes', 'q', 'kind', 'status_a', 'status_b', 'source_a', 'source_b'])) {
            throw new \InvalidArgumentException('Invalid comparison filters.');
        }
        $axes = $filters['axes'] ?? ['value'];
        if (!is_array($axes) || !array_is_list($axes) || count($axes) > 4 || array_diff($axes, self::AXES) || count($axes) !== count(array_unique($axes))) {
            throw new \InvalidArgumentException('Invalid difference axes.');
        }
        foreach (['q', 'kind', 'status_a', 'status_b', 'source_a', 'source_b'] as $key) {
            if (isset($filters[$key]) && (!is_string($filters[$key]) || strlen($filters[$key]) > 256)) {
                throw new \InvalidArgumentException('Invalid comparison filter.');
            }
        }
        return ['page' => $page, 'size' => $size, 'sort' => $sort, 'direction' => $direction,
            'axes' => $axes, 'q' => $filters['q'] ?? '', 'kind' => $filters['kind'] ?? '',
            'status_a' => $filters['status_a'] ?? '', 'status_b' => $filters['status_b'] ?? '',
            'source_a' => $filters['source_a'] ?? '', 'source_b' => $filters['source_b'] ?? ''];
    }

    private function matches(array $row, array $query): bool
    {
        if ($query['axes'] && !array_filter($query['axes'], static fn($axis) => $row['differences'][$axis])) { return false; }
        if ($query['kind'] !== '' && $row['a']['kind'] !== $query['kind'] && $row['b']['kind'] !== $query['kind']) { return false; }
        foreach (['a', 'b'] as $side) {
            if ($query['status_'.$side] !== '' && $row[$side]['status'] !== $query['status_'.$side]) { return false; }
            if ($query['source_'.$side] !== '' && !str_contains($this->lower((string)$row[$side]['_source_text']), $this->lower($query['source_'.$side]))) { return false; }
        }
        if ($query['q'] !== '') {
            $haystack = $this->lower($row['phrase'].' '.($row['a']['effective_value'] ?? '').' '.($row['b']['effective_value'] ?? ''));
            if (!str_contains($haystack, $this->lower($query['q']))) { return false; }
        }
        return true;
    }

    private function lower(string $text): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
    }
}
