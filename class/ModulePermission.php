<?php

//Attention, cette classe n'est pas utilisée partout EP
/**
 * Class ServiceUser
 * @deprecated 5.0.0
 */

namespace S2lowLegacy\Class;

use S2low\Security\Voter\TransactionAttribute;
use S2low\Security\Voter\TransactionScope;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

class ModulePermission
{
    private $module_name;

    public function __construct(ServiceUser $colleagues, $module_name)
    {
        $this->module_name = $module_name;
    }

    public function canView(User $me, User $owner)
    {
        return $this->isGranted(TransactionAttribute::View, $me, $owner);
    }

    public function canWrite(User $me, User $owner)
    {
        return $this->isGranted(TransactionAttribute::Write, $me, $owner);
    }

    private function isGranted(TransactionAttribute $attribute, User $me, User $owner): bool
    {
        $ownerId = $owner->getId();
        $ownerAuthorityId = $owner->get('authority_id');
        $transaction = new TransactionScope(
            $ownerId === null ? null : (int)$ownerId,
            $ownerAuthorityId === null ? null : (int)$ownerAuthorityId,
            $me->getModuleRights($this->module_name)
        );

        return LegacyObjectsManager::getObject(AuthorizationCheckerInterface::class)->isGranted($attribute, $transaction);
    }
}
