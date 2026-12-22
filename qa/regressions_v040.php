<?php
declare(strict_types=1);
// Standalone, no Magento needed: php qa/regressions_v040.php
use Del001\TranslationManager\Model\Workspace\{Catalog, Comparison};

$root = dirname(__DIR__);
require $root . '/Model/Workspace/Catalog.php';
require $root . '/Model/Workspace/Comparison.php';
$failed = 0;
$check = static function (string $name, bool $ok) use (&$failed): void {
    $failed += (int)!$ok;
    echo $ok ? 'PASS ' : 'FAIL ', $name, "\n";
};

// A role limited to this module must also own the parent of its menu entry, or admin login loops on "denied".
$acl = new DOMXPath((static function (string $f): DOMDocument { $d = new DOMDocument(); $d->load($f) || throw new RuntimeException($f); return $d; })($root . '/etc/acl.xml'));
$menu = simplexml_load_file($root . '/etc/adminhtml/menu.xml');
$adds = $menu->xpath('//add');
$check('menu entries found', (bool)$adds);
foreach ($adds as $add) {
    $parent = (string)$add['parent'];
    $resource = (string)$add['resource'];
    if (!str_starts_with($parent, 'Magento_')) { continue; }
    $check("ACL $resource is below $parent",
        $acl->query("//resource[@id='$parent']//resource[@id='$resource']")->length === 1);
}

// A detail built from one key must equal the same row of the full union.
$key = static fn(string $phrase): string => hash('sha256', $phrase);
$side = static function (int $store, array $values, array $overrides) use ($key): array {
    $rows = $maps = [];
    foreach ($values as $phrase => $value) {
        $rows[$key($phrase)] = ['key_hash' => $key($phrase), 'phrase' => $phrase, 'kind' => 'php', 'native_value' => $value,
            'native_js_value' => null, 'js_deployed' => 0, 'has_definition' => $value !== null, 'conflict' => 0,
            'sources' => [['id' => 's', 'order' => 1, 'effective' => true]]];
    }
    foreach ($overrides as $phrase => [$value, $deleted]) {
        $maps[$key($phrase)] = ['key_hash' => $key($phrase), 'phrase' => $phrase, 'value' => $value, 'is_deleted' => $deleted, 'revision' => 1];
    }
    $scope = ['store_id' => $store, 'locale' => 'l' . $store, 'theme_id' => 1];
    return ['context' => ['hash' => 'c', 'scope' => $scope], 'overrides' => ['c' => $maps], 'data' => [
        'meta' => ['store_id' => $store, 'area' => 'frontend', 'locales' => ['l' . $store]], 'request' => [],
        'sources' => ['s' => ['path' => 'i18n/x.csv', 'stage' => 'module', 'category' => 'module', 'module' => 'X_Y', 'package' => '', 'value' => 'v' . $store]],
        'contexts' => ['c' => ['scope' => $scope, 'store_code' => 's' . $store, 'chain' => [], 'rows' => $rows]]]];
};
$sides = [
    'a' => $side(1, ['Cart' => 'Cart', 'Empty' => '', 'Only A' => null], ['Cart' => ['Basket', 0]]),
    'b' => $side(2, ['Cart' => 'Panier', 'Empty' => 'Vide'], ['Only override' => ['x', 0], 'Removed' => ['y', 1]]),
];
$comparison = (new ReflectionClass(Comparison::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(Comparison::class, 'catalog'))->setValue($comparison, (new ReflectionClass(Catalog::class))->newInstanceWithoutConstructor());
$collect = new ReflectionMethod(Comparison::class, 'collect');
$only = new ReflectionMethod(Comparison::class, 'only');
$all = $collect->invoke($comparison, $sides);
$check('union has the 4 live keys', count($all) === 4);
foreach ($all as $hash => $row) {
    $check("detail equals union row: {$row['phrase']}", $collect->invoke($comparison, $only->invoke($comparison, $sides, $hash)) === [$hash => $row]);
}
$check('unknown key gives nothing', $collect->invoke($comparison, $only->invoke($comparison, $sides, $key('nope'))) === []);

// Import/export: the formula guard must be reversible, and only undone on our matrix files.
foreach (['CsvCodec', 'ResourceModel/Storage', 'Workspace/CsvMatrix'] as $file) { require "$root/Model/$file.php"; }
$cells = ['=1+1', '-- Select --', "'=x", "''+x", "\t@x", "l'eau", "'cité'", '', 'x=1'];
$codec = Del001\TranslationManager\Model\CsvCodec::class;
$check('formula guard is reversible', array_map([$codec, 'unprotect'], array_map([$codec, 'protect'], $cells)) === $cells);
$check('formulas are guarded', $codec::protect('=1+1') === "'=1+1" && $codec::protect("\t@x") === "'\t@x" && $codec::protect("l'eau") === "l'eau");
$csv = new Del001\TranslationManager\Model\Workspace\CsvMatrix();
$check('matrix import removes the guard', $csv->decode("key,fr_FR\n'-- a --,'=b\n")['rows'][0]['cells'] === ['-- a --', '=b']);
$check('standard import keeps the text', $csv->decode("'-- a --,'=b\n")['rows'][0]['cells'] === ["'-- a --", "'=b"]);
$storage = (new ReflectionClass(Del001\TranslationManager\Model\ResourceModel\Storage::class))->newInstanceWithoutConstructor();
$charset = new ReflectionProperty($storage, 'charset');
$charset->setValue($storage, 'utf8mb3');
$check('emoji refused on a 3-byte connection', !$storage->storable("a \u{1F600}") && $storage->storable("été \u{4F60}"));
$charset->setValue($storage, 'utf8mb4');
$check('emoji accepted with utf8mb4', $storage->storable("a \u{1F600}"));

// Static js-translation.json must be generated without overrides.
eval('namespace Magento\Framework; class Translate {}');
require "$root/Plugin/Translate.php";
$plugin = (new ReflectionClass(Del001\TranslationManager\Plugin\Translate::class))->newInstanceWithoutConstructor();
$translate = new Magento\Framework\Translate();
$map = new WeakMap();
$map[$translate] = ['Cart' => 'Panier'];
(new ReflectionProperty($plugin, 'overrides'))->setValue($plugin, $map);
$read = static fn(): array => $plugin->afterGetData($translate, ['Cart' => 'Cart']);
$inside = $plugin->withoutOverrides($read);
try { $plugin->withoutOverrides(static fn() => throw new LogicException()); } catch (LogicException) {}
$check('no override inside the static dictionary, back afterwards', $inside === ['Cart' => 'Cart'] && $read() === ['Cart' => 'Panier']);

// The dictionary version must depend on the overrides only, not on the row order.
require_once "$root/Model/Scope.php";
require "$root/Model/RuntimeDictionary.php";
$json = static fn(array $rows): string => (new class($rows) extends Del001\TranslationManager\Model\RuntimeDictionary {
    public function __construct(private array $rows) {}
    public function get(Del001\TranslationManager\Model\Scope $scope): array { return $this->rows; }
})->json(new Del001\TranslationManager\Model\Scope(1, 'fr_FR', 3));
$check('JS dictionary version ignores row order and follows values', $json(['a' => '1', 'b' => '2']) === $json(['b' => '2', 'a' => '1'])
    && $json(['a' => '1']) !== $json(['a' => '2']) && $json([]) === '{}' && !str_contains($json(['a' => '</script>']), '<'));
exit($failed ? 1 : 0);
