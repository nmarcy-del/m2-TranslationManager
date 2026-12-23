<?php
declare(strict_types=1);
namespace Del001\TranslationManager\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/** A role that can open the screen but not its parent menu loops on "access denied" at login. */
class GrantDel001Menu implements DataPatchInterface
{
    private const MENU = 'Del001_Core::del001';

    public function __construct(private readonly ModuleDataSetupInterface $setup) {}

    public function apply(): self
    {
        $db = $this->setup->getConnection();
        $table = $this->setup->getTable('authorization_rule');
        $roles = $db->fetchCol($db->select()->distinct()->from($table, 'role_id')
            ->where('resource_id = ?', 'Del001_TranslationManager::view')->where('permission = ?', 'allow'));
        if ($roles) {
            // Magento also stores refusals: replace the row instead of adding a second one.
            $db->delete($table, ['resource_id = ?' => self::MENU, 'role_id IN (?)' => $roles]);
            $db->insertMultiple($table, array_map(static fn($role): array =>
                ['role_id' => $role, 'resource_id' => self::MENU, 'privileges' => '', 'permission' => 'allow'], $roles));
        }
        return $this;
    }

    public static function getDependencies(): array { return []; }
    public function getAliases(): array { return []; }
}
