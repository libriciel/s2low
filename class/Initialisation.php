<?php

namespace S2lowLegacy\Class;

use S2lowLegacy\Lib\FrontController;
use S2lowLegacy\Lib\JSONoutput;
use S2lowLegacy\Lib\ObjectInstancier;
use S2lowLegacy\Lib\SQLQuery;
use S2lowLegacy\Model\AuthoritySQL;
use S2lowLegacy\Model\GroupSQL;
use S2lowLegacy\Model\ModuleSQL;
use S2lowLegacy\Model\UserSQL;

class Initialisation
{
    public const MODULENAMEACTES = 'actes';
    public const DROITSACTES = ['CS','TT'];
    public const MODULENAMEHELIOS = 'helios';
    public const MODULENAMEMAIL = 'mail';

    public function __construct(
        private readonly ModuleSQL $moduleSQL,
        private readonly UserSQL $userSQL,
        private readonly AuthoritySQL $authoritySQL,
        private readonly GroupSQL $groupSQL,
        private readonly Droit $droit,
        private readonly S2lowRedirect $s2lowRedirect,
        private readonly Authentification $authentification,
    ) {
    }

    /**
     * @throws \Exception
     */
    public function doInit(): InitData
    {
        $userId = $this->authentification->getUserIdRememberedInSession();
        if ($userId === null) {
            $me = new User();

            if (!$me->authenticate()) {
                $_SESSION['error'] = "Échec de l'authentification";
                header('Location: ' . Helpers::getLink('connexion-status'));
                exit();
            }
            $userId = (int)$me->getId();
        }

        $userInfo = $this->userSQL->getInfo($userId);

        $authorityInfo = $this->authoritySQL->getInfo($userInfo['authority_id']);


        $groupeInfo = null;
        if ($authorityInfo['authority_group_id']) {
            $groupeInfo = $this->groupSQL->getInfo($authorityInfo['authority_group_id']);
        }

        return new InitData(
            $userId,
            $userInfo,
            $authorityInfo,
            $groupeInfo,
        );
    }

    public function initModule(InitData $initData, string $module_name, array $droit_specific = []): ModuleData
    {
        $moduleInfo = $this->moduleSQL->getInfoByName($module_name);
        $droitModuleInfo = $this->moduleSQL->getInfoModuleAuthority(
            $moduleInfo['id'],
            $initData->userInfo['authority_id']
        );
        $permUser = $this->moduleSQL->getInfoPerms($moduleInfo['id'], $initData->userId);
        $modulesInfo = $this->moduleSQL->getModulesForUser($initData->userInfo);

        if (
            ! $this->droit->canAccess(
                $moduleInfo,
                $initData->userInfo,
                $initData->authorityInfo,
                $initData->groupeInfo,
                $droitModuleInfo,
                $permUser,
                $droit_specific
            )
        ) {
            $this->s2lowRedirect->redirect('/', 'Accès refusé');
        }
        return new ModuleData(
            $moduleInfo,
            $permUser,
            $modulesInfo,
            $module_name
        );
    }
}
