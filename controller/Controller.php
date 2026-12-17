<?php

namespace S2lowLegacy\Controller;

use Exception;
use S2low\DTO\AdministeringGroups;
use S2low\Enum\AdministeredModule;
use S2low\Repository\AuthorityRepository;
use S2low\Security\Voter\AdministrationAttribute;
use S2low\Security\Voter\AuthorityAttribute;
use S2low\Security\Voter\AuthorityScope;
use S2low\Security\Voter\GroupAttribute;
use S2lowLegacy\Class\HTMLLayout;
use S2lowLegacy\Class\Log;
use S2lowLegacy\Class\User;
use S2lowLegacy\Lib\Environnement;
use S2lowLegacy\Lib\JSONoutput;
use S2lowLegacy\Lib\ObjectInstancier;
use S2lowLegacy\Lib\RedirectException;
use S2lowLegacy\Lib\SQLQuery;
use S2lowLegacy\Model\MessageAdminSQL;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

class Controller
{
    private const string MASKED_GROUP_NAME = '*****';

    /**
     * @var User
     */
    protected $me;

    private $viewParameter;

    /**
     * @var ObjectInstancier
     */
    private $objectInstancier;


    private $files;

    public function __construct(ObjectInstancier $objectInstancier)
    {
        $this->objectInstancier = $objectInstancier;
        $this->viewParameter = array();
    }

    public function __get($key)
    {
        return $this->getViewParameter($key);
    }

    public function __set($key, $value)
    {
        $this->setViewParameter($key, $value);
    }

    public function isViewParameter($key)
    {
        return isset($this->viewParameter[$key]);
    }

    public function setViewParameter($key, $value)
    {
        $this->viewParameter[$key] = $value;
    }

    public function getViewParameter($key)
    {
        if (isset($this->viewParameter[$key])) {
            return $this->viewParameter[$key];
        }
        throw new Exception("parameter $key not found");
    }

    public function getAllViewParameter()
    {
        return $this->viewParameter;
    }

    public function setFiles($files)
    {
        $this->files = $files;
    }

    /**
     * @return Environnement
     */
    protected function getEnvironnement(): Environnement
    {
        return $this->objectInstancier->get(Environnement::class);
    }

    public function setErrorMessage($error_message)
    {
        $this->getEnvironnement()->session()->set('error', $error_message);
    }

    public function setMessage($message)
    {
        //En attendant mieux...
        $this->getEnvironnement()->session()->set('error', $message);
    }

    public function redirectSSL($url_path = "", $url_arg = "")
    {
        $url = trim(WEBSITE_SSL, "/") . "/" . trim($url_path, "/");
        if ($url_arg) {
            $url .= "?$url_arg";
        }
        if (!TESTING_ENVIRONNEMENT) {
            header("Location: $url");
            exit();
        }
        throw new RedirectException("Redirect to $url");
    }

    /**
     * @throws \S2lowLegacy\Lib\RedirectException
     */
    public function redirect($url, $error_message = "")
    {
        if ($error_message) {
            $this->setErrorMessage($error_message);
        }
        if (!TESTING_ENVIRONNEMENT) {
            header("Location: $url");
            exit();
        }
        throw new RedirectException("Redirect to $url with message : $error_message");
    }

    public function displayErrorAndExit($error_message, $url_redirect)
    {
        if ($this->isApiCall()) {
            $json = new JSONoutput();
            $json->displayErrorAndExit($error_message);
        } //@codeCoverageIgnore
        $this->setErrorMessage($error_message);
        if (TESTING_ENVIRONNEMENT) {
            throw new RedirectException("Redirect to $url_redirect with message : $error_message");
        }
        $this->redirectSSL($url_redirect);
    }

    //@codeCoverageIgnore

    public function displayAndExit($message, $url_redirect)
    {
        if ($this->isApiCall()) {
            $json = new JSONoutput();
            $json->displayAndExit($message);
        } //@codeCoverageIgnore
        $this->setErrorMessage($message);
        $this->redirectSSL($url_redirect);
    }

    //@codeCoverageIgnore


    public function verifUser()
    {
        $this->me = new User();
        if (! $this->me->authenticate()) {
            $this->displayErrorAndExit("Échec de l'authentification", "connexion-status");
        } // @codeCoverageIgnore
    }

    public function verifAdmin($authority_id = false)
    {
        $this->verifUser();

        if (! $this->isGranted(AdministrationAttribute::AnyAdmin)) {
            $this->displayErrorAndExit("Accès refusé", "");
        } // @codeCoverageIgnore
        if (! $authority_id || $this->isGranted(AdministrationAttribute::SuperAdmin)) {
            return;
        }
        if (! $this->isGranted(AuthorityAttribute::Administer, $this->getAuthorityScope($authority_id))) {
            $this->displayErrorAndExit("Accès refusé", "");
        } // @codeCoverageIgnore
    }

    /**
     * Le paramètre est un identifiant de groupe et non de collectivité : les statistiques Actes et
     * Helios se demandent par groupe, et un administrateur de groupe n'obtient que le sien.
     */
    public function verifGroupAdmin(int $authorityGroupId): void
    {
        $this->verifAdmin();
        if (! $this->isGranted(GroupAttribute::Administer, $authorityGroupId)) {
            $this->redirect(WEBSITE_SSL, "Accès refusé");
        } // @codeCoverageIgnore
    }

    /**
     * @throws \S2lowLegacy\Lib\RedirectException
     */
    public function verifSuperAdmin()
    {
        $this->verifAdmin();
        if (! $this->isGranted(AdministrationAttribute::SuperAdmin)) {
            $this->redirect(WEBSITE_SSL, 'Accès refusé');
        } // @codeCoverageIgnore
    }

    /**
     * @throws \S2lowLegacy\Lib\RedirectException
     */
    public function verifGroupOrSuperAdmin(): void
    {
        $this->verifAdmin();
        if (! $this->isGranted(AdministrationAttribute::GroupOrSuperAdmin)) {
            $this->displayErrorAndExit("Accès refusé", "");
        } // @codeCoverageIgnore
    }

    protected function isGranted(mixed $attribute, mixed $subject = null): bool
    {
        return $this->objectInstancier->get(AuthorizationCheckerInterface::class)->isGranted($attribute, $subject);
    }

    private function getAuthorityScope(int|string $authorityId): AuthorityScope
    {
        $authority = $this->objectInstancier->get(AuthorityRepository::class)->find($authorityId);
        if ($authority === null) {
            return AuthorityScope::unknown();
        }

        return AuthorityScope::existing($authority->id, $authority->administeringGroups);
    }

    /**
     * @param array<string, mixed> $authority
     * @return array<string, mixed>
     */
    protected function withoutOtherGroupNames(array $authority, int $myGroupId): array
    {
        $administeringGroups = AdministeringGroups::fromAuthorityInfo($authority);
        foreach (AdministeredModule::cases() as $module) {
            if (
                $administeringGroups->isDesignatedFor($module)
                && ! $administeringGroups->administers($module, $myGroupId)
            ) {
                $authority[$module->groupNameColumn()] = self::MASKED_GROUP_NAME;
            }
        }

        return $authority;
    }


    public function renderDefault()
    {
        $doc = new HTMLLayout();
        $doc->setTitle($this->getViewParameter('title'));

        $doc->openContainer();
        $doc->openSideBar();
        if ($this->me) {
            $doc->buildMenu($this->me);
        }

        $doc->addBody($this->getViewParameter('side_bar'));

        $doc->closeSideBar();
        $doc->openContent();

        ob_start();
        $this->render($this->getViewParameter('template_milieu'));
        $html = ob_get_contents();
        ob_end_clean();

        $doc->addBody($html);
        $doc->closeContent();
        $doc->closeContainer();

        $doc->buildFooter();

        $doc->display();
    }

    public function render($template)
    {
        foreach ($this->viewParameter as $key => $value) {
            $$key = $value;
        }
        include($template);
    }

    public function _actionBefore($controller, $action)
    {
        $this->setViewParameter('title', "S2low");
        $this->setViewParameter(
            'template_milieu',
            __DIR__ . "/../template/" . ucfirst($controller) . ucfirst($action) . ".php"
        );
        $this->setViewParameter('side_bar', false);
    }

    public function _actionAfter()
    {
        $this->renderDefault();
    }

    public function getRecuperateurGet()
    {
        return $this->getEnvironnement()->get();
    }

    public function getRecuperateurPost()
    {
        return $this->getEnvironnement()->post();
    }


    public function getFiles()
    {
        return $this->files;
    }

    public function isApiCall()
    {
        $recuperateur = $this->getRecuperateurGet();
        $api = $recuperateur->get('api');
        if ($api) {
            return true;
        }
        $recuperateur = $this->getRecuperateurPost();
        return $recuperateur->get('api');
    }

    /**
     * @return SQLQuery
     */
    public function getSQLQuery()
    {
        return $this->objectInstancier->get(SQLQuery::class);
    }

    public function getObjectInstancier()
    {
        return $this->objectInstancier;
    }

    public function controller_exit()
    {
        exit_wrapper();
    }

    public function log($message)
    {
        Log::newEntry(LOG_ISSUER_NAME, $message, 1, false, $this->me->get("role"), false, $this->me);
    }

    /**
     * @return MessageAdminSQL
     */
    protected function getMessageAdminSQL()
    {
        return $this->getObjectInstancier()->get(MessageAdminSQL::class);
    }

    public function getUser(): User
    {
        return $this->me;
    }
}
