<?php

declare(strict_types=1);

namespace App\Serializer;

/**
 * Formats de sérialisation des dates "jour" (colonnes DATE) : "2026-06-13", sans heure ni fuseau,
 * et des heures (colonnes TIME) : "14:30", sans date ni fuseau.
 *
 * Simple porte-constantes (ni entité, ni service) référencé dans les attributs #[Context] des entités :
 *   #[Context(
 *       normalizationContext: [DateTimeNormalizer::FORMAT_KEY => FormatDate::JOUR],
 *       denormalizationContext: [DateTimeNormalizer::FORMAT_KEY => FormatDate::JOUR_ENTREE],
 *   )]
 * Déclarer ce format explicite active aussi StrictDateDenormalizer, qui refuse les dates impossibles.
 */
final class FormatDate
{
    /** Format de sortie (JSON) : "2026-06-13". */
    public const string JOUR = 'Y-m-d';

    /**
     * Format d'entrée. Le "!" remet l'heure à 00:00:00 : sans lui, createFromFormat() prend l'heure courante,
     * et deux dates du même jour créées à des instants différents ne seraient plus égales (dateFin >= dateDebut,
     * dateEnvoi >= dateCommande… seraient faussées).
     */
    public const string JOUR_ENTREE = '!'.self::JOUR;

    /** Format des heures (colonnes TIME) en sortie : "14:30", sans secondes. */
    public const string HEURE = 'H:i';

    /**
     * Format d'entrée des heures. Le "!" fixe la date au 1970-01-01 : deux heures se comparent alors
     * sans dépendre du jour de la saisie.
     */
    public const string HEURE_ENTREE = '!'.self::HEURE;

    private function __construct()
    {
    }
}
