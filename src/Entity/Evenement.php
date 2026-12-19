<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\DateFilter;
use ApiPlatform\Doctrine\Orm\Filter\ExactFilter;
use ApiPlatform\Doctrine\Orm\Filter\PartialSearchFilter;
use ApiPlatform\Doctrine\Orm\Filter\SortFilter;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\Enum\StatutEvenement;
use App\Repository\EvenementRepository;
use App\Serializer\FormatDate;
use App\Validator\Montant;
use BcMath\Number;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: EvenementRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[ORM\Index(name: 'idx_evenement_date_debut', columns: ['date_debut'])]
#[ApiResource(
    description: 'Événement auquel on participe comme exposant. Le chiffre d\'affaires (CB + espèces) et la marge '
        .'sont calculés par l\'API : ne pas les envoyer. Supprimer un événement supprime ses commandes.',
    operations: [
        new GetCollection(openapi: new OpenApiOperation(description: 'Liste paginée (30 par page, `itemsPerPage` jusqu\'à 100), triée par date de début décroissante.'),
            parameters: [
                'titre' => new QueryParameter(filter: new PartialSearchFilter(), property: 'titre', description: 'Contient (insensible à la casse).'),
                'ville' => new QueryParameter(filter: new PartialSearchFilter(), property: 'ville', description: 'Contient (insensible à la casse).'),
                'organisateurNom' => new QueryParameter(filter: new PartialSearchFilter(), property: 'organisateurNom', description: 'Contient (insensible à la casse).'),
                'statut' => new QueryParameter(filter: new ExactFilter(), property: 'statut', description: '`prevu`, `termine` ou `annule`.'),
                'dateDebut' => new QueryParameter(filter: new DateFilter(), property: 'dateDebut', description: 'Bornes : `dateDebut[after]`, `[before]`, `[strictly_after]`, `[strictly_before]` (Y-m-d).'),
                'order[dateDebut]' => new QueryParameter(filter: new SortFilter(), property: 'dateDebut', description: '`asc` ou `desc`.'),
                'order[chiffreAffaires]' => new QueryParameter(filter: new SortFilter(), property: 'chiffreAffaires', description: '`asc` ou `desc`.'),
            ],
        ),
        new Get(),
        new Post(openapi: new OpenApiOperation(description: 'Crée un événement. `chiffreAffaires` est calculé (CB + espèces).')),
        new Patch(openapi: new OpenApiOperation(description: 'Modification partielle, en `application/merge-patch+json`. Changer `dateDebut` met à jour la date des commandes prises sur le stand.')),
        new Delete(openapi: new OpenApiOperation(description: 'Supprime l\'événement et ses commandes (cascade).')),
    ],
    normalizationContext: ['groups' => ['evenement:read']],
    denormalizationContext: ['groups' => ['evenement:write']],
    order: ['dateDebut' => 'DESC', 'id' => 'ASC'],
    security: "is_granted('ROLE_USER')",
)]
class Evenement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['evenement:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    #[Groups(['evenement:read', 'evenement:write'])]
    private ?string $titre = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 10000)]
    #[Groups(['evenement:read', 'evenement:write'])]
    private ?string $description = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull]
    #[Groups(['evenement:read', 'evenement:write'])]
    #[ApiProperty(schema: ['type' => 'string', 'format' => 'date', 'example' => '2026-06-13'])]
    #[Context(
        normalizationContext: [DateTimeNormalizer::FORMAT_KEY => FormatDate::JOUR],
        denormalizationContext: [DateTimeNormalizer::FORMAT_KEY => FormatDate::JOUR_ENTREE],
    )]
    private ?\DateTimeImmutable $dateDebut = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull]
    #[Assert\GreaterThanOrEqual(
        propertyPath: 'dateDebut',
        message: 'La date de fin doit être postérieure ou égale à la date de début.',
    )]
    #[Groups(['evenement:read', 'evenement:write'])]
    #[ApiProperty(schema: ['type' => 'string', 'format' => 'date', 'example' => '2026-06-14'])]
    #[Context(
        normalizationContext: [DateTimeNormalizer::FORMAT_KEY => FormatDate::JOUR],
        denormalizationContext: [DateTimeNormalizer::FORMAT_KEY => FormatDate::JOUR_ENTREE],
    )]
    private ?\DateTimeImmutable $dateFin = null;

    #[ORM\Column(type: Types::TIME_IMMUTABLE, nullable: true)]
    #[Groups(['evenement:read', 'evenement:write'])]
    #[ApiProperty(
        description: 'Heure de début (facultative), le premier jour',
        schema: ['type' => ['string', 'null'], 'pattern' => '^\d{2}:\d{2}$', 'example' => '10:00'],
    )]
    // Contrainte requise pour qu'une heure impossible ("25:00") donne une 422 sur ce champ, et non une 400.
    #[Assert\Type(\DateTimeImmutable::class)]
    #[Context(
        normalizationContext: [DateTimeNormalizer::FORMAT_KEY => FormatDate::HEURE],
        denormalizationContext: [DateTimeNormalizer::FORMAT_KEY => FormatDate::HEURE_ENTREE],
    )]
    private ?\DateTimeImmutable $heureDebut = null;

    #[ORM\Column(type: Types::TIME_IMMUTABLE, nullable: true)]
    #[Groups(['evenement:read', 'evenement:write'])]
    #[ApiProperty(
        description: 'Heure de fin (facultative), le dernier jour',
        schema: ['type' => ['string', 'null'], 'pattern' => '^\d{2}:\d{2}$', 'example' => '18:30'],
    )]
    // Contrainte requise pour qu'une heure impossible ("25:00") donne une 422 sur ce champ, et non une 400.
    #[Assert\Type(\DateTimeImmutable::class)]
    #[Context(
        normalizationContext: [DateTimeNormalizer::FORMAT_KEY => FormatDate::HEURE],
        denormalizationContext: [DateTimeNormalizer::FORMAT_KEY => FormatDate::HEURE_ENTREE],
    )]
    private ?\DateTimeImmutable $heureFin = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    #[Groups(['evenement:read', 'evenement:write'])]
    private ?string $organisateurNom = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    #[Groups(['evenement:read', 'evenement:write'])]
    private ?string $organisateurContact = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    #[Groups(['evenement:read', 'evenement:write'])]
    private ?string $lieu = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    #[Groups(['evenement:read', 'evenement:write'])]
    private ?string $ville = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    #[Montant]
    #[Groups(['evenement:read', 'evenement:write'])]
    #[ApiProperty(description: "Prix demandé par l'organisateur pour participer", example: '150.00')]
    private ?string $prix = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    #[Montant]
    #[Groups(['evenement:read', 'evenement:write'])]
    #[ApiProperty(example: '40.00')]
    private ?string $coutRepas = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    #[Montant]
    #[Groups(['evenement:read', 'evenement:write'])]
    #[ApiProperty(example: '85.50')]
    private ?string $coutDeplacement = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    #[Montant]
    #[Groups(['evenement:read', 'evenement:write'])]
    #[ApiProperty(example: '120.00')]
    private ?string $coutHebergement = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    #[Montant]
    #[Groups(['evenement:read', 'evenement:write'])]
    #[ApiProperty(description: 'Ventes encaissées par carte bancaire', example: '950.00')]
    private ?string $paiementCb = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    #[Montant]
    #[Groups(['evenement:read', 'evenement:write'])]
    #[ApiProperty(description: 'Ventes encaissées en espèces', example: '300.00')]
    private ?string $paiementEspeces = null;

    /**
     * CB + espèces, recalculé à chaque modification d'un paiement (lecture seule dans l'API).
     * Stocké plutôt que calculé à la volée pour garder le tri SQL `order[chiffreAffaires]`.
     */
    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    #[Groups(['evenement:read'])]
    #[ApiProperty(description: 'Total des ventes (CB + espèces), calculé', example: '1250.00')]
    private ?string $chiffreAffaires = null;

    /**
     * Commandes prises sur le stand. Non exposé dans l'API : sert à répercuter un changement de date
     * de début sur la date de commande. Supprimées avec l'événement (ON DELETE CASCADE côté Commande).
     *
     * @var Collection<int, Commande>
     */
    #[ORM\OneToMany(targetEntity: Commande::class, mappedBy: 'evenement')]
    private Collection $commandes;

    #[ORM\Column(length: 20, enumType: StatutEvenement::class)]
    #[Assert\NotNull]
    #[Groups(['evenement:read', 'evenement:write'])]
    private StatutEvenement $statut = StatutEvenement::Prevu;

    #[ORM\Column]
    #[Groups(['evenement:read'])]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column]
    #[Groups(['evenement:read'])]
    private ?\DateTimeImmutable $updatedAt = null;

    public function __construct()
    {
        $this->commandes = new ArrayCollection();
    }

    /**
     * Le CA (CB + espèces) doit tenir dans une colonne DECIMAL(10,2).
     */
    #[Assert\Callback]
    public function validerChiffreAffaires(ExecutionContextInterface $context): void
    {
        if (!Montant::estValide($this->paiementCb) || !Montant::estValide($this->paiementEspeces)) {
            return; // Format déjà signalé par #[Montant] sur chaque paiement.
        }

        if (new Number($this->paiementCb) + new Number($this->paiementEspeces) > new Number(Montant::MAXIMUM)) {
            $context->buildViolation('Le chiffre d\'affaires total (CB + espèces) dépasse 99 999 999,99 €.')
                ->atPath('paiementEspeces')
                ->addViolation();
        }
    }

    /**
     * Sur une seule journée, l'heure de fin suit l'heure de début. Sur plusieurs jours, les heures portent
     * sur des jours différents (début le premier jour, fin le dernier) : aucune contrainte entre elles.
     */
    #[Assert\Callback]
    public function validerHoraires(ExecutionContextInterface $context): void
    {
        if (null === $this->dateDebut || null === $this->dateFin || null === $this->heureDebut || null === $this->heureFin) {
            return;
        }

        // Comparaison sur le texte : indépendante de la date technique portée par les objets "heure".
        $memeJour = $this->dateDebut->format(FormatDate::JOUR) === $this->dateFin->format(FormatDate::JOUR);
        if ($memeJour && $this->heureFin->format(FormatDate::HEURE) <= $this->heureDebut->format(FormatDate::HEURE)) {
            $context->buildViolation('L\'heure de fin doit être postérieure à l\'heure de début pour un événement d\'une journée.')
                ->atPath('heureFin')
                ->addViolation();
        }
    }

    #[ORM\PrePersist]
    public function initialiserDates(): void
    {
        $now = new \DateTimeImmutable();
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    #[ORM\PreUpdate]
    public function majDateModification(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    /**
     * Marge = CA - (prix + repas + déplacement + hébergement). Calculée, jamais stockée.
     */
    #[Groups(['evenement:read'])]
    #[ApiProperty(description: 'CA - (prix + repas + déplacement + hébergement)', example: '854.50')]
    public function getMarge(): string
    {
        $marge = new Number($this->chiffreAffaires ?? '0')
            - new Number($this->prix ?? '0')
            - new Number($this->coutRepas ?? '0')
            - new Number($this->coutDeplacement ?? '0')
            - new Number($this->coutHebergement ?? '0');

        return $marge->round(2)->value;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitre(): ?string
    {
        return $this->titre;
    }

    public function setTitre(string $titre): static
    {
        $this->titre = trim($titre);

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getDateDebut(): ?\DateTimeImmutable
    {
        return $this->dateDebut;
    }

    public function setDateDebut(\DateTimeImmutable $dateDebut): static
    {
        $this->dateDebut = $dateDebut;

        // La date de commande d'une commande prise sur le stand suit la date de début de l'événement.
        foreach ($this->commandes as $commande) {
            $commande->synchroniserDateCommande();
        }

        return $this;
    }

    public function getDateFin(): ?\DateTimeImmutable
    {
        return $this->dateFin;
    }

    public function setDateFin(\DateTimeImmutable $dateFin): static
    {
        $this->dateFin = $dateFin;

        return $this;
    }

    public function getHeureDebut(): ?\DateTimeImmutable
    {
        return $this->heureDebut;
    }

    public function setHeureDebut(?\DateTimeImmutable $heureDebut): static
    {
        $this->heureDebut = $heureDebut;

        return $this;
    }

    public function getHeureFin(): ?\DateTimeImmutable
    {
        return $this->heureFin;
    }

    public function setHeureFin(?\DateTimeImmutable $heureFin): static
    {
        $this->heureFin = $heureFin;

        return $this;
    }

    public function getOrganisateurNom(): ?string
    {
        return $this->organisateurNom;
    }

    public function setOrganisateurNom(string $organisateurNom): static
    {
        $this->organisateurNom = trim($organisateurNom);

        return $this;
    }

    public function getOrganisateurContact(): ?string
    {
        return $this->organisateurContact;
    }

    public function setOrganisateurContact(?string $organisateurContact): static
    {
        $this->organisateurContact = $organisateurContact;

        return $this;
    }

    public function getLieu(): ?string
    {
        return $this->lieu;
    }

    public function setLieu(string $lieu): static
    {
        $this->lieu = trim($lieu);

        return $this;
    }

    public function getVille(): ?string
    {
        return $this->ville;
    }

    public function setVille(string $ville): static
    {
        $this->ville = trim($ville);

        return $this;
    }

    public function getPrix(): ?string
    {
        return $this->prix;
    }

    public function setPrix(string $prix): static
    {
        $this->prix = $prix;

        return $this;
    }

    public function getCoutRepas(): ?string
    {
        return $this->coutRepas;
    }

    public function setCoutRepas(string $coutRepas): static
    {
        $this->coutRepas = $coutRepas;

        return $this;
    }

    public function getCoutDeplacement(): ?string
    {
        return $this->coutDeplacement;
    }

    public function setCoutDeplacement(string $coutDeplacement): static
    {
        $this->coutDeplacement = $coutDeplacement;

        return $this;
    }

    public function getCoutHebergement(): ?string
    {
        return $this->coutHebergement;
    }

    public function setCoutHebergement(string $coutHebergement): static
    {
        $this->coutHebergement = $coutHebergement;

        return $this;
    }

    public function getPaiementCb(): ?string
    {
        return $this->paiementCb;
    }

    public function setPaiementCb(string $paiementCb): static
    {
        $this->paiementCb = $paiementCb;
        $this->recalculerChiffreAffaires();

        return $this;
    }

    public function getPaiementEspeces(): ?string
    {
        return $this->paiementEspeces;
    }

    public function setPaiementEspeces(string $paiementEspeces): static
    {
        $this->paiementEspeces = $paiementEspeces;
        $this->recalculerChiffreAffaires();

        return $this;
    }

    public function getChiffreAffaires(): ?string
    {
        return $this->chiffreAffaires;
    }

    /**
     * CA = CB + espèces. Laissé à null tant qu'un paiement est absent ou mal formé :
     * la validation le signale, et BcMath lèverait une exception sur une chaîne invalide.
     */
    private function recalculerChiffreAffaires(): void
    {
        $this->chiffreAffaires = Montant::estValide($this->paiementCb) && Montant::estValide($this->paiementEspeces)
            ? (new Number($this->paiementCb) + new Number($this->paiementEspeces))->round(2)->value
            : null;
    }

    /**
     * @return Collection<int, Commande>
     */
    public function getCommandes(): Collection
    {
        return $this->commandes;
    }

    public function getStatut(): StatutEvenement
    {
        return $this->statut;
    }

    public function setStatut(StatutEvenement $statut): static
    {
        $this->statut = $statut;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
