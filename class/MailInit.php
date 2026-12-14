<?php

namespace S2lowLegacy\Class;

use S2low\Security\Voter\ModuleAttribute;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

class MailInit
{
    /**
     * @return array|void
     */
    public static function getIdentificationParameters()
    {
        $module = new Module();
        if (!$module->initByName("mail")) {
            $_SESSION["error"] = "Erreur d'initialisation du module";
            header("Location: " . WEBSITE_SSL);
            exit();
        }

        $me = new User();

        if (!$me->authenticate()) {
            $_SESSION["error"] = "Échec de l'authentification";
            header("Location: " . Helpers::getLink("connexion-status"));
            exit();
        }

        if (! LegacyObjectsManager::getObject(AuthorizationCheckerInterface::class)->isGranted(ModuleAttribute::AgentEdit, $me->getModuleRights('mail'))) {
            $_SESSION["error"] = "Accès refusé";
            header("Location: " . WEBSITE_SSL);
            exit();
        }

        $myAuthority = new Authority($me->get("authority_id"));
        return array($module, $me, $myAuthority);
    }
}
