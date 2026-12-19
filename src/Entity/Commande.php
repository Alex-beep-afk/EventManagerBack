<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Doctrine\Common\Filter\OrderFilterInterface;
use ApiPlatform\Doctrine\Orm\Filter\ExactFilter;
use ApiPlatform\Doctrine\Orm\Filter\IriFilter;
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
use App\Enum\CanalCommande;
use App\Enum\StatutCommande;
use App\Repository\CommandeRepository;
use App\Serializer\FormatDate;
use App\Validator\MontantOptionnel;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Commande client.
 *  - canal « evenement » : prise sur un stand, rattachée à un Evenement ; la date de commande est la date de début
 *    de l'événement (copiée et tenue à jour automatiquement), le montant est facultatif (déjà dans le CA de l'événement) ;
 *  - canaux en ligne (site, réseaux…) : aucun événement, date de commande et montant obligatoires.
 */
#[ORM\Entity(repositoryClass: CommandeRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[ORM\Index(name: 'idx_commande_deadline', columns: ['deadline'])]
#[ORM\Index(name: 'idx_commande_date_commande', columns: ['date_commande'])]
#[ApiResource(
    description: 'Commande client. Canal `evenement` : liée à un événement, datée par lui, montant facultatif. '
        .'Canaux en ligne (`site`, `instagram`, `facebook`, `tiktok`, `whatsapp`, `autre`) : sans événement, '
        .'`dateCommande` et `montant` obligatoires.',
    operations: [
        new GetCollection(openapi: new OpenApiOperation(description: 'Liste paginée, triée par deadline la plus proche (commandes sans deadline en dernier).'),
            parameters: [
                'clientNom' => new QueryParameter(filter: new PartialSearchFilter(), property: 'clientNom', description: 'Contient (insensible à la casse).'),
                'statut' => new QueryParameter(filter: new ExactFilter(), property: 'statut', description: '`passee`, `faite`, `envoyee` ou `recue`.'),
                'canal' => new QueryParameter(filter: new ExactFilter(), property: 'canal', description: '`evenement`, `site`, `instagram`, `facebook`, `tiktok`, `whatsapp` ou `autre`.'),
                // IriFilter : convertit "/api/evenements/3" en entité avant de comparer la relation.
                'evenement' => new QueryParameter(filter: new IriFilter(), property: 'evenement', description: 'IRI de l\'événement, ex : `/api/evenements/3`.'),
                'order[deadline]' => new QueryParameter(filter: new SortFilter(OrderFilterInterface::NULLS_LARGEST), property: 'deadline', description: '`asc` (sans deadline en dernier) ou `desc` (sans deadline en premier).'),
                'order[dateCommande]' => new QueryParameter(filter: new SortFilter(), property: 'dateCommande', description: '`asc` ou `desc`.'),
            ],
        ),
        new Get(),
        new Post(openapi: new OpenApiOperation(description: 'Crée une commande. Pour le canal `evenement`, la `dateCommande` envoyée est ignorée (= début de l\'événement).')),
        new Patch(openapi: new OpenApiOperation(description: 'Modification partielle, en `application/merge-patch+json`.')),
        new Delete(),
    ],
    normalizationContext: ['groups' => ['commande:read']],
    denormalizationContext: ['groups' => ['commande:write']],
    // Tri par défaut (deadline la plus proche, sans deadline en dernier) : App\Doctrine\TriCollectionExtension.
    security: "is_granted('ROLE_USER')",
)]
class Commande
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['commande:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 20, enumType: CanalCommande::class)]
    #[Assert\NotNull]
    #[Groups(['commande:read', 'commande:write'])]
    private CanalCommande $canal = CanalCommande::Evenement;

    /** Obligatoire pour le canal « evenement », interdit pour les canaux en ligne (cf. validerSelonCanal). */
    #[ORM\ManyToOne(inversedBy: 'commandes')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    #[Groups(['commande:read', 'commande:write'])]
    #[ApiProperty(example: '/api/evenements/1')]
    private ?Evenement $evenement = null;

    /**
     * Saisie pour une commande en ligne ; pour une commande d'événement, toujours égale à la date de début
     * de l'événement (la valeur envoyée est ignorée). Stockée pour permettre le tri `order[dateCommande]`.
     */
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Groups(['commande:read', 'commande:write'])]
    #[ApiProperty(schema: ['type' => 'string', 'format' => 'date', 'example' => '2026-11-03'])]
    // Contrainte requise pour qu'une date impossible ("2026-02-30") donne une 422 sur ce champ, et non une 400.
    #[Assert\Type(\DateTimeImmutable::class)]
    #[Context(
        normalizationContext: [DateTimeNormalizer::FORMAT_KEY => FormatDate::JOUR],
        denormalizationContext: [DateTimeNormalizer::FORMAT_KEY => FormatDate::JOUR_ENTREE],
    )]
    private ?\DateTimeImmutable $dateCommande = null;

    #[ORM\Column(length: 20, enumType: StatutCommande::class)]
    #[Assert\NotNull]
    #[Groups(['commande:read', 'commande:write'])]
    private StatutCommande $statut = StatutCommande::Passee;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    #[Groups(['commande:read', 'commande:write'])]
    private ?string $clientNom = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    #[Groups(['commande:read', 'commande:write'])]
    private ?string $article = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 10000)]
    #[Groups(['commande:read', 'commande:write'])]
    private ?string $description = null;

    #[ORM\Column(length: 500)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 500)]
    #[Groups(['commande:read', 'commande:write'])]
    private ?string $adresse = null;

    #[ORM\Column(length: 30)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 30)]
    #[Assert\Regex(pattern: '/^\+?[\d\s.()-]+$/', message: 'Numéro de téléphone invalide.')]
    #[Assert\Regex(pattern: '/(?:\D*\d){6}/', message: 'Numéro de téléphone invalide (6 chiffres minimum).')]
    #[Groups(['commande:read', 'commande:write'])]
    #[ApiProperty(example: '06 12 34 56 78')]
    private ?string $telephone = null;

    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    #[Groups(['commande:read', 'commande:write'])]
    private ?string $email = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2, nullable: true)]
    #[MontantOptionnel]
    #[Groups(['commande:read', 'commande:write'])]
    #[ApiProperty(description: 'Obligatoire pour une commande en ligne ; facultatif sur un stand (déjà compté dans le CA de l\'événement)', example: '79.00')]
    private ?string $montant = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Groups(['commande:read', 'commande:write'])]
    #[ApiProperty(schema: ['type' => ['string', 'null'], 'format' => 'date', 'example' => '2026-11-08'])]
    // Contrainte requise pour qu'une date impossible ("2026-02-30") donne une 422 sur ce champ, et non une 400.
    #[Assert\Type(\DateTimeImmutable::class)]
    #[Context(
        normalizationContext: [DateTimeNormalizer::FORMAT_KEY => FormatDate::JOUR],
        denormalizationContext: [DateTimeNormalizer::FORMAT_KEY => FormatDate::JOUR_ENTREE],
    )]
    private ?\DateTimeImmutable $dateEnvoi = null;

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    #[Groups(['commande:read', 'commande:write'])]
    #[ApiProperty(description: 'Numéro de suivi du colis, format libre selon le transporteur', example: '6A12345678901')]
    private ?string $numeroSuivi = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Groups(['commande:read', 'commande:write'])]
    #[ApiProperty(schema: ['type' => ['string', 'null'], 'format' => 'date', 'example' => '2026-11-12'])]
    // Contrainte requise pour qu'une date impossible ("2026-02-30") donne une 422 sur ce champ, et non une 400.
    #[Assert\Type(\DateTimeImmutable::class)]
    #[Context(
        normalizationContext: [DateTimeNormalizer::FORMAT_KEY => FormatDate::JOUR],
        denormalizationContext: [DateTimeNormalizer::FORMAT_KEY => FormatDate::JOUR_ENTREE],
    )]
    private ?\DateTimeImmutable $deadline = null;

    #[ORM\Column]
    #[Groups(['commande:read'])]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column]
    #[Groups(['commande:read'])]
    private ?\DateTimeImmutable $updatedAt = null;

    /**
     * Règles qui dépendent de plusieurs champs (canal, statut, dates).
     */
    #[Assert\Callback]
    public function validerSelonCanal(ExecutionContextInterface $context): void
    {
        $violation = static fn (string $chemin, string $message) => $context->buildViolation($message)->atPath($chemin)->addViolation();

        if ($this->canal->estEnLigne()) {
            if (null !== $this->evenement) {
                $violation('evenement', 'Une commande en ligne ne doit pas être liée à un événement.');
            }
            if (null === $this->dateCommande) {
                $violation('dateCommande', 'La date de commande est obligatoire pour une commande en ligne.');
            }
            if (null === $this->montant) {
                $violation('montant', 'Le montant est obligatoire pour une commande en ligne (0 si offert).');
            }
        } elseif (null === $this->evenement) {
            $violation('evenement', 'Choisissez l\'événement pendant lequel la commande a été passée.');
        }

        if ($this->statut->estExpediee() && null === $this->dateEnvoi) {
            $violation('dateEnvoi', 'La date d\'envoi est obligatoire pour une commande envoyée ou reçue.');
        }

        if (null !== $this->dateCommande) {
            if (null !== $this->dateEnvoi && $this->dateEnvoi < $this->dateCommande) {
                $violation('dateEnvoi', 'La date d\'envoi ne peut pas précéder la date de commande.');
            }
            if (null !== $this->deadline && $this->deadline < $this->dateCommande) {
                $violation('deadline', 'La deadline ne peut pas précéder la date de commande.');
            }
        }
    }

    /**
     * Commande d'événement : la date de commande suit la date de début de l'événement.
     * Appelée à chaque changement de canal / événement / date, et par Evenement::setDateDebut().
     */
    public function synchroniserDateCommande(): void
    {
        if (!$this->canal->estEnLigne() && null !== $this->evenement?->getDateDebut()) {
            $this->dateCommande = $this->evenement->getDateDebut();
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

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCanal(): CanalCommande
    {
        return $this->canal;
    }

    public function setCanal(CanalCommande $canal): static
    {
        $this->canal = $canal;
        $this->synchroniserDateCommande();

        return $this;
    }

    public function getEvenement(): ?Evenement
    {
        return $this->evenement;
    }

    public function setEvenement(?Evenement $evenement): static
    {
        // Côté inverse tenu à jour : Evenement::setDateDebut() doit voir cette commande dès maintenant.
        if ($this->evenement !== $evenement) {
            $this->evenement?->getCommandes()->removeElement($this);
            if (null !== $evenement && !$evenement->getCommandes()->contains($this)) {
                $evenement->getCommandes()->add($this);
            }
        }
        $this->evenement = $evenement;
        $this->synchroniserDateCommande();

        return $this;
    }

    public function getDateCommande(): ?\DateTimeImmutable
    {
        return $this->dateCommande;
    }

    public function setDateCommande(?\DateTimeImmutable $dateCommande): static
    {
        $this->dateCommande = $dateCommande;
        // Ordre de désérialisation non garanti : la date de l'événement reprend la main si besoin.
        $this->synchroniserDateCommande();

        return $this;
    }

    public function getStatut(): StatutCommande
    {
        return $this->statut;
    }

    public function setStatut(StatutCommande $statut): static
    {
        $this->statut = $statut;

        return $this;
    }

    public function getClientNom(): ?string
    {
        return $this->clientNom;
    }

    public function setClientNom(string $clientNom): static
    {
        $this->clientNom = trim($clientNom);

        return $this;
    }

    public function getArticle(): ?string
    {
        return $this->article;
    }

    public function setArticle(string $article): static
    {
        $this->article = trim($article);

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = self::nullSiVide($description);

        return $this;
    }

    public function getAdresse(): ?string
    {
        return $this->adresse;
    }

    public function setAdresse(string $adresse): static
    {
        $this->adresse = trim($adresse);

        return $this;
    }

    public function getTelephone(): ?string
    {
        return $this->telephone;
    }

    public function setTelephone(string $telephone): static
    {
        $this->telephone = trim($telephone);

        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = self::nullSiVide(null === $email ? null : trim($email));

        return $this;
    }

    public function getMontant(): ?string
    {
        return $this->montant;
    }

    public function setMontant(?string $montant): static
    {
        // "" -> null : Regex ignore la chaîne vide, que la colonne DECIMAL refuserait.
        $this->montant = self::nullSiVide($montant);

        return $this;
    }

    public function getDateEnvoi(): ?\DateTimeImmutable
    {
        return $this->dateEnvoi;
    }

    public function setDateEnvoi(?\DateTimeImmutable $dateEnvoi): static
    {
        $this->dateEnvoi = $dateEnvoi;

        return $this;
    }

    public function getNumeroSuivi(): ?string
    {
        return $this->numeroSuivi;
    }

    public function setNumeroSuivi(?string $numeroSuivi): static
    {
        $this->numeroSuivi = self::nullSiVide(null === $numeroSuivi ? null : trim($numeroSuivi));

        return $this;
    }

    public function getDeadline(): ?\DateTimeImmutable
    {
        return $this->deadline;
    }

    public function setDeadline(?\DateTimeImmutable $deadline): static
    {
        $this->deadline = $deadline;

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

    private static function nullSiVide(?string $valeur): ?string
    {
        return null === $valeur || '' === trim($valeur) ? null : $valeur;
    }
}
