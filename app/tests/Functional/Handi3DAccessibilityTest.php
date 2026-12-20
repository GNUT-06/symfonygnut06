<?php

namespace App\Tests\Functional;

final class Handi3DAccessibilityTest extends WebTestCase
{
    public function testInfographicAccessibility(): void
    {
        $crawler = $this->client->request('GET', '/Handi-3D');
        self::assertResponseIsSuccessful();

        $image = $crawler->filter('img[src*="handi-3d-infographie.webp"]');
        self::assertCount(1, $image);
        self::assertSame(
            "GNUT 06 : des mondes virtuels, des liens réels. De l'isolement à l'inclusion grâce aux technologies immersives.",
            $image->attr('alt')
        );
        self::assertNotSame('true', $image->attr('aria-hidden'));

        $description = $crawler->filter('#handi-3d-infographie-description');
        self::assertCount(1, $description);
        self::assertSame('details', $description->nodeName());
        self::assertNull($description->attr('open'));
        self::assertCount(1, $description->filter('summary'));
        self::assertSame("Lire la version textuelle de l'infographie Handi-3D", $description->filter('summary')->text());
        self::assertCount(1, $description->filter('h2'));
        self::assertCount(2, $description->filter('h3'));
        self::assertCount(5, $description->filter('h4'));

        foreach ([
            "Un pont symbolise le passage de l'isolement et de l'exclusion vers l'inclusion",
            "Les travailleurs indépendants handicapés (TIH) sont souvent isolés et exclus des réseaux professionnels.",
            "Un environnement médicalisé ou une mobilité réduite peuvent limiter les occasions de s'évader et de nouer des liens.",
            "Nous organisons des séances de réalité virtuelle dans les hôpitaux et les maisons de retraite, pour s'évader du quotidien.",
            "Une plateforme de réalité virtuelle pour rompre l'isolement et mettre les TIH en relation avec les entreprises.",
            "Nous proposons des stages d'initiation aux nouvelles technologies pour renforcer l'autonomie.",
        ] as $expected) {
            self::assertStringContainsString($expected, $description->text());
        }
        self::assertCount(1, $crawler->filter('.hero-section a[href="https://framevr.io/handi-metavers"]'));
    }
}
