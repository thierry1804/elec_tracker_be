<?php

namespace App\Import;

use App\Compteur\Rattachement;
use App\Entity\Achat;
use App\Entity\Compteur;
use App\Entity\Parametres;
use App\Entity\Releve;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Import groupé, transactionnel et idempotent, rattaché à l'utilisateur connecté.
 * Une ressource dont l'id existe déjà pour cet utilisateur est ignorée (jamais écrasée).
 */
final class ImportService
{
    public const MAX_ROWS = 20000;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ValidatorInterface $validator,
    ) {
    }

    /**
     * @return array{created: array<string,int>, skipped: array<string,int>}|list<array{propertyPath: string, message: string}>
     *                                                                                                                       un résultat, ou la liste des violations (rien n'est alors écrit)
     */
    public function import(User $user, ImportRequest $request): array
    {
        $rows = 0;
        foreach ($request->compteurs as $c) {
            $rows += 1 + \count($c->achats) + \count($c->releves);
        }
        if ($rows > self::MAX_ROWS) {
            return [['propertyPath' => 'compteurs', 'message' => sprintf('Trop de lignes (%d, maximum %d).', $rows, self::MAX_ROWS)]];
        }

        $violations = [];
        $created = ['compteurs' => 0, 'achats' => 0, 'releves' => 0, 'parametres' => 0];
        $skipped = ['compteurs' => 0, 'achats' => 0, 'releves' => 0, 'parametres' => 0];

        $existing = [
            Compteur::class => $this->existingEntities(Compteur::class, $user),
            Achat::class => $this->existingIds(Achat::class, $user),
            Releve::class => $this->existingIds(Releve::class, $user),
        ];
        $seen = ['compteurs' => [], 'achats' => [], 'releves' => []];
        /** @var list<object> $toPersist */
        $toPersist = [];
        $compteursByClientId = $existing[Compteur::class];
        /** @var array<int, array{Compteur, ?string}> $nouveaux compteurs créés et parent demandé, par position dans la requête */
        $nouveaux = [];

        foreach ($request->compteurs as $i => $dto) {
            $path = sprintf('compteurs[%d]', $i);
            if (isset($seen['compteurs'][$dto->id])) {
                $violations[] = ['propertyPath' => $path.'.id', 'message' => 'Id en double dans la requête.'];
                continue;
            }
            $seen['compteurs'][$dto->id] = true;

            $compteur = $compteursByClientId[$dto->id] ?? null;
            if (null === $compteur) {
                $compteur = (new Compteur())->setUser($user)->setId($dto->id)->setNom($dto->nom)->setMode($dto->mode);
                array_push($violations, ...$this->validate($compteur, $path));
                $toPersist[] = $compteur;
                $nouveaux[$i] = [$compteur, $dto->parentId];
                $compteursByClientId[$dto->id] = $compteur;
                ++$created['compteurs'];
            } else {
                ++$skipped['compteurs'];
            }

            foreach ($dto->achats as $j => $a) {
                $apath = sprintf('%s.achats[%d]', $path, $j);
                if (isset($existing[Achat::class][$a->id]) || isset($seen['achats'][$a->id])) {
                    ++$skipped['achats'];
                    continue;
                }
                $seen['achats'][$a->id] = true;
                $achat = (new Achat())->setUser($user)->setId($a->id)->setCompteur($compteur)->setDate($a->date)
                    ->setMontantAr($a->montantAr)->setCreditKwh($a->creditKwh)->setPrixUnitaireArPerKwh($a->prixUnitaireArPerKwh);
                array_push($violations, ...$this->validate($achat, $apath));
                $toPersist[] = $achat;
                ++$created['achats'];
            }

            foreach ($dto->releves as $j => $r) {
                $rpath = sprintf('%s.releves[%d]', $path, $j);
                if (isset($existing[Releve::class][$r->id]) || isset($seen['releves'][$r->id])) {
                    ++$skipped['releves'];
                    continue;
                }
                $seen['releves'][$r->id] = true;
                $releve = (new Releve())->setUser($user)->setId($r->id)->setCompteur($compteur)->setDate($r->date)
                    ->setCreditRestantKwh($r->creditRestantKwh)->setFromAchat($r->fromAchat);
                array_push($violations, ...$this->validate($releve, $rpath));
                $toPersist[] = $releve;
                ++$created['releves'];
            }
        }

        // Second passage : un principal peut être listé après ses divisionnaires.
        array_push($violations, ...$this->rattacher($nouveaux, $compteursByClientId));

        // Les paramètres ne sont importés que si l'utilisateur n'en a pas encore enregistré.
        if (null !== $request->parametres) {
            if (null !== $this->em->getRepository(Parametres::class)->findOneBy(['user' => $user])) {
                ++$skipped['parametres'];
            } else {
                $p = $request->parametres;
                $parametres = (new Parametres($user))
                    ->setBudgetMensuelAr($p->budgetMensuelAr)->setObjectifKwhMois($p->objectifKwhMois)
                    ->setUniteAffichage($p->uniteAffichage)->setArrondiMontant($p->arrondiMontant)
                    ->setPeriodeGraphiques($p->periodeGraphiques)->setEvenementsParMois($p->evenementsParMois)
                    ->setModePrincipal($p->modePrincipal)
                    ->setCompteurActif(null !== $p->compteurActifId ? ($compteursByClientId[$p->compteurActifId] ?? null) : null);
                array_push($violations, ...$this->validate($parametres, 'parametres'));
                $toPersist[] = $parametres;
                ++$created['parametres'];
            }
        }

        if ([] !== $violations) {
            return $violations;
        }

        $this->em->wrapInTransaction(function () use ($toPersist): void {
            foreach ($toPersist as $entity) {
                $this->em->persist($entity);
            }
            $this->em->flush();
        });

        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * @param array<int, array{Compteur, ?string}> $nouveaux
     * @param array<string, Compteur>              $compteurs par id client
     *
     * @return list<array{propertyPath: string, message: string}>
     */
    private function rattacher(array $nouveaux, array $compteurs): array
    {
        $out = [];
        // Un compteur pas encore enregistré n'a de divisionnaires que parmi ceux de la requête.
        $principaux = new \SplObjectStorage();
        foreach ($nouveaux as $i => [$compteur, $parentId]) {
            if (null === $parentId) {
                continue;
            }
            $parent = $compteurs[$parentId] ?? null;
            if (null === $parent) {
                $out[] = ['propertyPath' => sprintf('compteurs[%d].parentId', $i), 'message' => 'Compteur principal introuvable.'];
                continue;
            }
            $compteur->setParent($parent);
            $principaux[$parent] = true;
        }

        // Les règles ne se vérifient qu'une fois tous les liens posés.
        foreach ($nouveaux as $i => [$compteur]) {
            if (null !== $erreur = Rattachement::erreur($compteur, isset($principaux[$compteur]))) {
                $out[] = ['propertyPath' => sprintf('compteurs[%d].parentId', $i), 'message' => $erreur];
            }
        }

        return $out;
    }

    /** @return list<array{propertyPath: string, message: string}> */
    private function validate(object $entity, string $path): array
    {
        $out = [];
        /** @var ConstraintViolationInterface $v */
        foreach ($this->validator->validate($entity) as $v) {
            $out[] = ['propertyPath' => $path.'.'.$v->getPropertyPath(), 'message' => (string) $v->getMessage()];
        }

        return $out;
    }

    /** @return array<string, Compteur> */
    private function existingEntities(string $class, User $user): array
    {
        $map = [];
        foreach ($this->em->getRepository($class)->findBy(['user' => $user]) as $entity) {
            $map[$entity->getId()] = $entity;
        }

        return $map;
    }

    /** @return array<string, true> */
    private function existingIds(string $class, User $user): array
    {
        $rows = $this->em->createQueryBuilder()->select('e.id')->from($class, 'e')
            ->where('e.user = :u')->setParameter('u', $user)->getQuery()->getScalarResult();

        return array_fill_keys(array_column($rows, 'id'), true);
    }
}
