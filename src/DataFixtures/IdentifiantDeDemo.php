<?php

declare(strict_types=1);

namespace App\DataFixtures;

use Symfony\Component\Uid\Uuid;

/**
 * Identifiants UUIDv7 déterministes pour les données de démo (dev et test uniquement).
 *
 * Objectif : qu'un même piano ou une même commande de démo garde la même adresse après chaque
 * `doctrine:fixtures:load`. Les entités ne changent pas (ADR 0001 et 0005) : la story force l'identifiant
 * par réflexion (`Zenstruck\Foundry\force()`), cette classe ne fait que calculer la valeur.
 *
 * Structure (RFC 9562, version 7) : 48 bits d'horodatage en millisecondes (date de base fixe + 1 seconde
 * par rang, donc l'ordre de création = l'ordre des identifiants), version 7, variante RFC 4122, puis
 * 74 bits tirés d'un SHA-256 de la clé.
 */
final class IdentifiantDeDemo
{
    /** 2026-01-01T00:00:00Z en millisecondes. */
    private const BASE_MS = 1_767_225_600_000;

    private function __construct()
    {
    }

    /**
     * @param string $cle  clé stable de l'élément (nom du piano, clé de la commande...)
     * @param int    $rang rang de création, à partir de 0 : un rang plus grand donne un UUID plus grand
     */
    public static function uuidV7(string $cle, int $rang): Uuid
    {
        if ($rang < 0) {
            throw new \InvalidArgumentException('Le rang doit être positif ou nul.');
        }

        $hash = hash('sha256', $cle, true);
        $timestamp = self::BASE_MS + $rang * 1000;

        // 6 octets d'horodatage (big endian), puis 10 octets issus du hachage.
        $octets = substr(pack('J', $timestamp), 2, 6).substr($hash, 0, 10);
        $octets[6] = \chr((\ord($octets[6]) & 0x0F) | 0x70); // version 7
        $octets[8] = \chr((\ord($octets[8]) & 0x3F) | 0x80); // variante RFC 4122

        return Uuid::fromBinary($octets);
    }
}
