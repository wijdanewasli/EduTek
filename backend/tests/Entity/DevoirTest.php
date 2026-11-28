<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Devoir;
use App\Entity\SoumissionDevoir;
use PHPUnit\Framework\TestCase;

final class DevoirTest extends TestCase
{
    public function testDevoirNonPublieEstFerme(): void
    {
        $devoir = (new Devoir())->setDateLimite(new \DateTimeImmutable('+1 day'));

        self::assertFalse($devoir->estOuvert());
    }

    public function testDevoirPublieAvantLimiteEstOuvert(): void
    {
        $devoir = (new Devoir())->setDateLimite(new \DateTimeImmutable('+1 day'));
        $devoir->publier();

        self::assertTrue($devoir->estOuvert());
    }

    public function testSoumissionApresLimiteEstEnRetard(): void
    {
        $devoir = (new Devoir())->setDateLimite(new \DateTimeImmutable('2026-01-10'));
        $soumission = (new SoumissionDevoir())->setDevoir($devoir);

        $soumission->deposer('rapport.pdf', new \DateTimeImmutable('2026-01-11'));

        self::assertTrue($soumission->isEnRetard());
    }

    public function testNoteSuperieureAuBaremeEstRefusee(): void
    {
        $devoir = (new Devoir())->setBareme(20.0);
        $soumission = (new SoumissionDevoir())->setDevoir($devoir);

        $this->expectException(\InvalidArgumentException::class);
        $soumission->noter(25.0);
    }
}