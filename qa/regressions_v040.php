<?php
declare(strict_types=1);
// Standalone, no Magento needed: php qa/regressions_v040.php
use Del001\TranslationManager\Model\Workspace\{Catalog, Comparison, Reading};

$root = dirname(__DIR__);
require $root . '/Model/Workspace/Catalog.php';
require $root . '/Model/Workspace/Comparison.php';
require $root . '/Model/Workspace/Reading.php';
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
    $check("menu entry {$add['id']} is in the shared Del001 menu", $parent === 'Del001_Core::del001');
    $check("ACL $resource is below $parent",
        $acl->query("//resource[@id='$parent']//resource[@id='$resource']")->length === 1);
}

// The index is chosen automatically: a dictionary created after indexing must make it obsolete.
$dictionary = sys_get_temp_dir() . '/tm-' . bin2hex(random_bytes(6)) . '.csv';
$check('expected dictionary still absent: index valid', Reading::filesUnchanged([$dictionary => null]));
file_put_contents($dictionary, 'a,b');
$check('expected dictionary created: index obsolete', !Reading::filesUnchanged([$dictionary => null]));
unlink($dictionary);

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

// Emails and the checkout REST API must use the storefront overrides, whatever the area of the request.
eval('namespace Magento\Framework\App; class State { public function __construct(private string $area) {} public function getAreaCode() { return $this->area; } }
    namespace Magento\Framework\Locale; interface ResolverInterface {} namespace Magento\Framework\View; interface DesignInterface {}
    namespace Magento\Store\Model; interface StoreManagerInterface {} namespace Magento\Framework\View\Design\Theme; interface ThemeProviderInterface {}');
require "$root/Model/CurrentScope.php";
$theme = static fn($id) => new class($id) { public function __construct(private $id) {} public function getId() { return $this->id; } };
$scopeFor = static fn(string $request, ?string $asked, $configured = '3') => (new Del001\TranslationManager\Model\CurrentScope(new Magento\Framework\App\State($request),
    new class implements Magento\Framework\Locale\ResolverInterface {},
    new class($theme(5), $configured) implements Magento\Framework\View\DesignInterface { public function __construct(private $t, private $c) {} public function getDesignTheme() { return $this->t; } public function getConfigurationDesignTheme() { return $this->c; } },
    new class($theme(2)) implements Magento\Store\Model\StoreManagerInterface { public function __construct(private $s) {} public function getStore() { return $this->s; } },
    new class($theme(4)) implements Magento\Framework\View\Design\Theme\ThemeProviderInterface { public function __construct(private $t) {} public function getThemeByFullPath($p) { return $p === 'frontend/Magento/luma' ? $this->t : null; } }))->get('fr_FR', $asked);
$is = static fn($s, int $store, int $theme, string $area): bool => [$s->storeId, $s->themeId, $s->area] === [$store, $theme, $area];
$check('REST uses the storefront scope and its configured theme', $is($scopeFor('webapi_rest', null), 2, 3, 'frontend') && $is($scopeFor('webapi_rest', null, 'Magento/luma'), 2, 4, 'frontend'));
$check('an email sent from REST or the admin uses the storefront scope', $is($scopeFor('webapi_rest', 'frontend'), 2, 5, 'frontend') && $is($scopeFor('adminhtml', 'frontend'), 2, 5, 'frontend') && $is($scopeFor('adminhtml', null), 0, 5, 'adminhtml'));
// Dormant overrides: only the scope hash is stored, so the scope is found again from the existing Store Views, locales and themes.
require "$root/Model/Workspace/Dormant.php";
$dormant = Del001\TranslationManager\Model\Workspace\Dormant::class;
$scopeOf = static fn(...$a) => new Del001\TranslationManager\Model\Scope(...$a);
$old = $scopeOf(2, 'fr_FR', 4); $admin = $scopeOf(0, 'en_US', 9, 'adminhtml');
$found = $dormant::identify([$old->hash(), $admin->hash(), 'gone'], [1, 2], ['invalid', 'en_US', 'fr_FR'], ['frontend' => [3, 4], 'adminhtml' => [9]]);
$check('dormant scopes are identified, a deleted one stays unknown', $found === [$old->hash() => $old->toArray(), $admin->hash() => $admin->toArray(), 'gone' => null]);
$check('old theme and deleted scope are dormant, unresolved website is not judged', $dormant::isDormant($old->toArray(), [], 9) && $dormant::isDormant(null, [], 9) && !$dormant::isDormant($old->toArray(), [2 => 0], 9));
$check('an admin override sleeps only with another admin theme', !$dormant::isDormant($admin->toArray(), [], 9) && $dormant::isDormant($admin->toArray(), [], 8) && !$dormant::isDormant($admin->toArray(), [], 0));
exit($failed ? 1 : 0);
