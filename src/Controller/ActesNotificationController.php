<?php

namespace S2low\Controller;

use ActesTransaction;
use Exception;
use S2low\Security\Voter\ModuleAttribute;
use S2low\Security\Voter\TransactionAttribute;
use S2low\Security\Voter\TransactionScope;
use S2lowLegacy\Class\actes\ActesNotification;
use S2lowLegacy\Class\actes\TypeTransaction;
use S2lowLegacy\Class\Helpers;
use S2lowLegacy\Class\Module;
use S2lowLegacy\Class\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Annotation\Route;

class ActesNotificationController extends \Symfony\Bundle\FrameworkBundle\Controller\AbstractController
{
    private ActesNotification $actesNotification;

    public function __construct(
        ActesNotification $actesNotification,
        #[Autowire('%app.website_ssl_url%')]
        private readonly string $websiteSslUrl,
    ) {
        $this->actesNotification = $actesNotification;
    }

    #[Route(
        path: '/modules/actes/actes_transac_notify.php',
        name: 'app_modules_actes_transac_notify',
    )]
    public function notify()
    {
        // Instanciation du module courant
        $module = new Module();
        if (!$module->initByName("actes")) {
            Helpers :: returnAndExit(1, "Erreur d'initialisation du module", $this->websiteSslUrl);
        }

        $me = new User();

        $sortie = "";

        if (!$me->authenticate()) {
            Helpers :: returnAndExit(1, "Échec de l'authentification", Helpers::getLink("connexion-status"));
        }

// Un super admin ne peut pas accéder à cette page
        $moduleRights = $me->getModuleRights('actes');
        if (! $this->isGranted(ModuleAttribute::AgentEdit, $moduleRights)) {
            Helpers :: returnAndExit(1, "Accès refusé", $this->websiteSslUrl);
        }

        $liste_id = array ();

        if (Helpers :: getVarFromPost("id")) {
            $liste_id[] = Helpers :: getVarFromPost("id");
        } else {
            $liste_id = Helpers :: getVarFromPost("liste_id");
        }

        if (! $liste_id) {
            Helpers :: returnAndExit(1, "Pas d'identifiant de transaction spécifié.", Helpers::getLink("/modules/actes/index.php"));
        }

        $msg = "";

        foreach ($liste_id as $id) {
            $severity = 1;
            $trans = new ActesTransaction();
            $trans->setId($id);

            if (! $trans->init()) {
                Helpers :: returnAndExit(1, "Erreur d'initialisation de la transaction.", Helpers::getLink("/modules/actes/index.php"));
            }

            $owner = new User($trans->get("user_id"));
            $owner->init();

            //Vérification du type de transaction
            if (!$trans->isType(TypeTransaction::TransmissionActe)) {
                Helpers::returnAndExit(
                    1,
                    'Ce type de transaction ne peut pas être notifié.',
                    Helpers::getLink('/modules/actes/actes_transac_show.php?id=') . $trans->getId()
                );
            }

            // Vérification des permissions
            $transaction = new TransactionScope(
                $owner->getId() === null ? null : (int)$owner->getId(),
                $owner->get('authority_id') === null ? null : (int)$owner->get('authority_id'),
                $moduleRights
            );
            if (! $this->isGranted(TransactionAttribute::Write, $transaction)) {
                Helpers :: returnAndExit(1, "Accès refusé.", Helpers::getLink("/modules/actes/index.php"));
            }

            $broadcastEmail = Helpers :: getVarFromPost("broadcast_email");
            if ($broadcastEmail) {
                if ($trans->setNotification(implode(',', Helpers :: getVarFromPost("broadcast_email")), (Helpers :: getVarFromPost("send_sources") == 'on') ? 1 : 0)) {
                    $severity = 1;
                    $msg = "Notification manuelle de la transaction " . $id;
                    $sortie .= $msg;
                } else {
                    $severity = 3;
                    $msg = "Erreur lors de la notification de la transaction " . $id;
                    $sortie .= $msg;
                }
            }
            try {
                $this->actesNotification->sendNotificationManuel($id);
            } catch (Exception $e) {
                $severity = 3;
                $msg = "Erreur lors de la notification : " . $e->getMessage();
                $sortie .= $msg;
            }
        }


        if (count($liste_id) == 1) {
            $retour = Helpers::getLink("/modules/actes/actes_transac_show.php?id=") . $liste_id[0];
        } else {
            $retour = Helpers::getLink("/modules/actes/index.php");
        }
        $status = 0;
        Helpers :: returnAndExit($status, $sortie, $retour);
    }
}
