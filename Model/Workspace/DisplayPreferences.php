<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Model\Workspace;

use Del001\TranslationManager\Model\ResourceModel\Storage;

/** Private, versioned display settings. Never stores comparison/catalog tokens or translated text. */
class DisplayPreferences
{
    public const SCHEMA_VERSION = 1;

    public function __construct(private Storage $storage) {}

    public static function defaults(): array
    {
        return [
            'density' => 'comfortable',
            'page_size' => 50,
            'sort' => 'phrase',
            'direction' => 'ASC',
            'axes' => ['value'],
            'columns' => ['differences' => true, 'explanation' => true],
        ];
    }

    /** @param mixed $input The complete, strictly whitelisted preference object. */
    public static function validate($input): array
    {
        if (!is_array($input) || count($input) !== count(self::defaults()) ||
            array_diff(array_keys($input), array_keys(self::defaults())) !== []) {
            throw new \InvalidArgumentException('Invalid display preference fields.');
        }
        if (!is_string($input['density']) || !in_array($input['density'], ['comfortable', 'compact'], true)) {
            throw new \InvalidArgumentException('Invalid display density.');
        }
        if (!is_int($input['page_size']) || !in_array($input['page_size'], [25, 50, 100, 200], true)) {
            throw new \InvalidArgumentException('Invalid display page size.');
        }
        if (!is_string($input['sort']) || !in_array($input['sort'], ['phrase', 'value_a', 'value_b', 'difference'], true)) {
            throw new \InvalidArgumentException('Invalid display sort.');
        }
        if (!is_string($input['direction']) || !in_array($input['direction'], ['ASC', 'DESC'], true)) {
            throw new \InvalidArgumentException('Invalid display direction.');
        }
        $allowed = ['value', 'definition', 'presence', 'provenance'];
        if (!is_array($input['axes']) || !array_is_list($input['axes']) || count($input['axes']) > 4 ||
            count($input['axes']) !== count(array_unique(array_filter($input['axes'], 'is_string'))) ||
            count(array_filter($input['axes'], static fn($v) => !is_string($v) || !in_array($v, $allowed, true))) > 0) {
            throw new \InvalidArgumentException('Invalid display comparison axes.');
        }
        if (!is_array($input['columns']) || count($input['columns']) !== 2 ||
            array_diff(array_keys($input['columns']), ['differences', 'explanation']) !== [] ||
            !is_bool($input['columns']['differences']) || !is_bool($input['columns']['explanation'])) {
            throw new \InvalidArgumentException('Invalid display columns.');
        }
        $json = json_encode($input, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($json) > 8192) {
            throw new \InvalidArgumentException('Display preferences exceed 8 KiB.');
        }
        return [
            'density' => $input['density'], 'page_size' => $input['page_size'],
            'sort' => $input['sort'], 'direction' => $input['direction'],
            'axes' => array_values($input['axes']),
            'columns' => ['differences' => $input['columns']['differences'], 'explanation' => $input['columns']['explanation']],
        ];
    }

    private function revision(array $request): int
    {
        if (($request['schema_version'] ?? null) !== self::SCHEMA_VERSION ||
            !isset($request['revision']) || !is_int($request['revision']) || $request['revision'] < 0) {
            throw new \InvalidArgumentException('Invalid display preference schema or revision.');
        }
        if (array_diff(array_keys($request), ['schema_version', 'revision', 'preferences']) !== []) {
            throw new \InvalidArgumentException('Unexpected display preference request fields.');
        }
        return $request['revision'];
    }

    public function get(int $adminId): array
    {
        if ($adminId < 1) { throw new \UnexpectedValueException('Authenticated administrator required.'); }
        $db = $this->storage->db();
        $row = $db->fetchRow($db->select()->from($this->storage->table('admin_preference'))
            ->where('admin_user_id = ?', $adminId));
        if (!$row) {
            return ['schema_version' => self::SCHEMA_VERSION, 'revision' => 0, 'preferences' => self::defaults()];
        }
        if ((int)$row['schema_version'] !== self::SCHEMA_VERSION) {
            return ['schema_version' => self::SCHEMA_VERSION, 'revision' => (int)$row['revision'],
                'preferences' => self::defaults(), 'reset_required' => true];
        }
        try {
            $preferences = self::validate(json_decode((string)$row['payload'], true, 16, JSON_THROW_ON_ERROR));
        } catch (\InvalidArgumentException|\JsonException $e) {
            // Do not silently accept corrupted settings. Expose the current revision
            // so the admin can explicitly reset them without bypassing concurrency.
            return ['schema_version' => self::SCHEMA_VERSION, 'revision' => (int)$row['revision'],
                'preferences' => self::defaults(), 'reset_required' => true];
        }
        return ['schema_version' => self::SCHEMA_VERSION, 'revision' => (int)$row['revision'], 'preferences' => $preferences];
    }

    public function save(int $adminId, array $request): array
    {
        $revision = $this->revision($request);
        if (!array_key_exists('preferences', $request)) {
            throw new \InvalidArgumentException('Display preferences are required.');
        }
        return $this->write($adminId, $revision, self::validate($request['preferences']));
    }

    public function reset(int $adminId, array $request): array
    {
        $revision = $this->revision($request);
        if (array_key_exists('preferences', $request)) {
            throw new \InvalidArgumentException('Reset does not accept display preferences.');
        }
        return $this->write($adminId, $revision, self::defaults());
    }

    private function write(int $adminId, int $revision, array $preferences): array
    {
        if ($adminId < 1) { throw new \UnexpectedValueException('Authenticated administrator required.'); }
        if ($revision === PHP_INT_MAX) { throw new \DomainException('Display preference revision limit reached.'); }
        $db = $this->storage->db();
        $table = $this->storage->table('admin_preference');
        $newRevision = $revision + 1;
        $payload = json_encode($preferences, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($revision === 0) {
            try {
                $db->insert($table, ['admin_user_id' => $adminId, 'schema_version' => self::SCHEMA_VERSION,
                    'revision' => $newRevision, 'payload' => $payload]);
            } catch (\Throwable $e) {
                // Concurrent first write -> conflict. Preserve unrelated database failures.
                $existing = $db->fetchOne($db->select()->from($table, 'revision')->where('admin_user_id = ?', $adminId));
                if ($existing !== false) { throw new \DomainException('Display preferences changed in another tab. Reload before saving.', 0, $e); }
                throw $e;
            }
        } else {
            $count = $db->update($table, ['revision' => $newRevision, 'schema_version' => self::SCHEMA_VERSION,
                'payload' => $payload], ['admin_user_id = ?' => $adminId, 'revision = ?' => $revision]);
            if ($count !== 1) {
                throw new \DomainException('Display preferences changed in another tab. Reload before saving.');
            }
        }
        return ['schema_version' => self::SCHEMA_VERSION, 'revision' => $newRevision, 'preferences' => $preferences];
    }
}
