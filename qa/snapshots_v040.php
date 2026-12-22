<?php
declare(strict_types=1);
// Standalone, no Magento needed: php qa/snapshots_v040.php
namespace Psr\Log { interface LoggerInterface {} }
namespace Magento\Framework\Lock { interface LockManagerInterface {} }
namespace Del001\TranslationManager\Model\ResourceModel {
    class Storage {
        public array $jobs = [];
        public function db(): self { return $this; }
        public function table(string $name): string { return $name; }
        public function select(): self { return $this; }
        public function from(...$a): self { return $this; }
        public function where(...$a): self { return $this; }
        public function fetchAll($q): array { return $this->jobs; }
    }
}
namespace {
    use Del001\TranslationManager\Model\ResourceModel\Storage;
    use Del001\TranslationManager\Model\Workspace\{CapacityException, Gate, SnapshotLifecycle};

    foreach (['CapacityException', 'Gate', 'SnapshotLifecycle'] as $class) { require dirname(__DIR__) . "/Model/Workspace/$class.php"; }
    $locks = new class implements \Magento\Framework\Lock\LockManagerInterface {
        public function lock($n, $t = -1) { return true; }
        public function unlock($n) { return true; }
    };
    $logger = new class implements \Psr\Log\LoggerInterface { public function __call($n, $a) {} };
    $s = new SnapshotLifecycle(new Storage(), new Gate($locks), $logger);
    $dir = sys_get_temp_dir() . '/tm-snap-' . bin2hex(random_bytes(6)) . '/workspaces';
    mkdir($dir, 0700, true);
    $failed = 0;
    $check = static function (string $name, bool $ok) use (&$failed): void { $failed += (int)!$ok; echo $ok ? 'PASS ' : 'FAIL ', $name, "\n"; };
    $refused = static function (callable $f, string $type = \InvalidArgumentException::class): bool { try { $f(); return false; } catch (\Throwable $e) { return $e instanceof $type; } };
    $file = static fn(string $token): string => "$dir/$token.json";
    // Rewrites the readable header, as if the hour had passed.
    $age = static function (string $token) use ($file): void {
        file_put_contents($file($token), preg_replace('/"expires":\d+/', '"expires":1', file_get_contents($file($token)), 1));
    };
    try {
        $catalog = ['type' => 'catalog', 'mode' => 'direct', 'contexts' => ['scope1' => ['rows' => array_fill(0, 2000, "Clé d'été \u{1F600}")]]];
        $a = $s->put($dir, $catalog, 7);
        $data = $s->read($dir, $a, 7);
        unset($data['owner'], $data['expires']);
        $check('round trip is identical', $data === $catalog);
        $check('stored compressed, mode 0600', filesize($file($a)) * 10 < strlen(json_encode($catalog)) && (fileperms($file($a)) & 0777) === 0600);
        $check('another admin is refused', $refused(fn() => $s->read($dir, $a, 8)));
        $check('clear_direct finds the scope', array_keys($s->targets($dir, 'clear_direct', 'scope1')) === ["$a.json"] && !$s->targets($dir, 'clear_direct', 'other'));

        $preview = $s->put($dir, ['type' => 'compare-session', 'catalog_tokens' => [$a]], 7);
        $age($a);
        $s->cleanup($dir);
        $check('expired catalogue kept while a live session needs it', is_file($file($a)));
        $age($preview);
        $s->cleanup($dir);
        $check('both removed once the session expires', !is_file($file($a)) && !is_file($file($preview)));

        $old = str_repeat('a', 32);
        file_put_contents($file($old), json_encode(['type' => 'catalog', 'owner' => 7, 'expires' => time() + 60, 'x' => 1]));
        $check('plain JSON from an older version is readable', $s->read($dir, $old, 7)['x'] === 1);
        file_put_contents($file($old), json_encode(['type' => 'catalog', 'owner' => 7, 'expires' => 1]));
        $s->cleanup($dir);
        $check('expired plain JSON is removed', !is_file($file($old)));

        $bad = $s->put($dir, $catalog, 7);
        $age($bad);
        file_put_contents($file($bad), substr(file_get_contents($file($bad)), 0, -20));
        $check('truncated file is refused', $refused(fn() => $s->read($dir, $bad, 7)));
        $s->cleanup($dir);
        $check('truncated file is reported, never purged', is_file($file($bad)) && $s->inventory($dir)['invalid'] === 1);

        $check('64 MiB limit applies to the JSON, not the compressed size',
            $refused(fn() => $s->put($dir, ['type' => 'x', 'v' => str_repeat('a', SnapshotLifecycle::MAX_SNAPSHOT)], 7), CapacityException::class));
    } finally {
        array_map('unlink', glob("$dir/*"));
        @unlink(dirname($dir) . '/snapshot-cleanup.json');
        rmdir($dir);
        rmdir(dirname($dir));
    }
    exit($failed ? 1 : 0);
}
