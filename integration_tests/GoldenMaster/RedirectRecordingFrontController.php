<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

use S2lowLegacy\Lib\FrontController;
use S2lowLegacy\Lib\ObjectInstancier;
use RuntimeException;
use S2lowLegacy\Lib\RedirectException;

// Reproduit FrontController::go() en gardant la RedirectException que l'original avale : en test, les redirections
// de Controller lèvent cette exception au lieu d'envoyer « Location » puis exit(). location() rend l'adresse
// qu'elles enverraient hors test.
final class RedirectRecordingFrontController extends FrontController
{
    private const string REDIRECT_MESSAGE = '/^Redirect to (\S*)/';

    private ?RedirectException $redirect = null;

    public function __construct(private readonly ObjectInstancier $controllers)
    {
        parent::__construct($controllers);
    }

    public function go($controller, $action): void
    {
        $controllerObject = $this->controllers->get("S2lowLegacy\Controller\\{$controller}Controller");
        $controllerObject->setFiles($_FILES);
        try {
            $controllerObject->_actionBefore($controller, $action);
            $controllerObject->{"{$action}Action"}();
            $controllerObject->_actionAfter();
        } catch (RedirectException $redirect) {
            $this->redirect = $redirect;
        }
    }

    public function location(): ?string
    {
        if ($this->redirect === null) {
            return null;
        }
        if (preg_match(self::REDIRECT_MESSAGE, $this->redirect->getMessage(), $match) !== 1) {
            throw new RuntimeException('Redirection non reconnue : ' . $this->redirect->getMessage());
        }

        // Hors test, displayErrorAndExit() redirige par redirectSSL(), qui préfixe le chemin par WEBSITE_SSL.
        if ($this->redirect->getTrace()[0]['function'] === 'displayErrorAndExit') {
            return trim(WEBSITE_SSL, '/') . '/' . trim($match[1], '/');
        }

        return $match[1];
    }
}
