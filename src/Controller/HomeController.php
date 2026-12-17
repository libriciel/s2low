<?php

namespace S2low\Controller;

use DateTimeImmutable;
use S2low\Repository\AuthorityRepository;
use S2low\Security\SecurityUser;
use S2lowLegacy\Model\GroupSQL;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

class HomeController extends AbstractController
{
    #[Route('/', name: 'index', methods: ['GET'])]
    public function index(
        #[CurrentUser]
        SecurityUser $user,
        AuthorityRepository $authorityRepository,
        GroupSQL $groupSQL,
    ): Response {
        $authorityName = $authorityRepository->find($user->getAuthorityId())?->name;

        // Le groupe annoncé est celui de l'utilisateur : sa collectivité en désigne un par module,
        // et ce n'est pas d'elle qu'il tient son rôle d'administrateur de groupe.
        $authorityGroupId = $user->getAuthorityGroupId();
        $group = $authorityGroupId ? $groupSQL->getInfo($authorityGroupId) : false;
        $groupName = $group ? $group['name'] : 'Aucun groupe';

        $now = new DateTimeImmutable();
        $interval = $now->diff($user->getCertExpirationDate());
        $days_left = (int) $interval->format('%r%a');

        return $this->render('index.html.twig', [
            'nb_day_before_certificate_expire' => $days_left,
            'authority_name' => $authorityName,
            'group_name' => $groupName,
        ]);
    }
}
