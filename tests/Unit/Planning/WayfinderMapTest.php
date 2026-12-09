<?php

declare(strict_types=1);

namespace Tests\Unit\Planning;

use App\Domain\Planning\WayfinderMap\Event\WayfinderMapCreated;
use App\Domain\Planning\WayfinderMap\Exception\WayfinderMapInputRejected;
use App\Domain\Planning\WayfinderMap\WayfinderMap;
use App\Domain\Planning\WayfinderMap\WayfinderMapContent;
use App\Domain\Planning\WayfinderMap\WayfinderMapId;
use App\Domain\Planning\WayfinderMap\WayfinderMapSlug;
use App\Domain\Workspace\Project\ProjectId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * Class WayfinderMapTest
 */
final class WayfinderMapTest extends TestCase
{
    /**
     * Preserves independent identity and normalized content without embedding narrative in the event
     */
    public function testCreationAndReplay(): void
    {
        $mapId = WayfinderMapId::generate();
        $projectId = ProjectId::generate();
        $created = WayfinderMap::create(
            $mapId,
            $projectId,
            new WayfinderMapSlug('  Planning-Authority '),
            new WayfinderMapContent(" Reach a decision\r\n- preserve evidence ", '  One accepted result  ')
        );
        $persisted = $created->getCreation()->toArray();
        self::assertSame([
            'map_id'         => $mapId->toString(),
            'project_id'     => $projectId->toString(),
            'slug'           => 'planning-authority',
            'content_digest' => hash(
                'sha256',
                '{"destination":"Reach a decision\n- preserve evidence","done_condition":"One accepted result"}'
            )
        ], $persisted);
        $replayed = WayfinderMap::replay(
            WayfinderMapCreated::fromArray($persisted),
            new WayfinderMapContent("Reach a decision\n- preserve evidence", 'One accepted result')
        );
        self::assertEquals($created, $replayed);
        self::assertSame('wayfinder-map/'.$mapId->toString().'/1', $replayed->getCreation()->contentKey());
    }

    /**
     * Refuses to replay content that differs from the recorded creation fact
     */
    public function testRejectsDigestMismatch(): void
    {
        $map = WayfinderMap::create(
            WayfinderMapId::generate(),
            ProjectId::generate(),
            new WayfinderMapSlug('path'),
            new WayfinderMapContent('Original', 'Done')
        );
        $this->expectException(UnexpectedValueException::class);
        WayfinderMap::replay($map->getCreation(), new WayfinderMapContent('Different', 'Done'));
    }

    /**
     * Fails closed on an invalid digest during event reconstruction
     */
    public function testRejectsMalformedDigest(): void
    {
        $this->expectException(UnexpectedValueException::class);
        WayfinderMapCreated::fromArray([
            'map_id'         => WayfinderMapId::generate()->toString(),
            'project_id'     => ProjectId::generate()->toString(),
            'slug'           => 'path',
            'content_digest' => 'invalid'
        ]);
    }

    /**
     * Rejects ambiguous or oversized names
     */
    #[DataProvider('invalidSlugs')]
    public function testRejectsInvalidSlug(string $value): void
    {
        $this->expectException(WayfinderMapInputRejected::class);
        new WayfinderMapSlug($value);
    }

    /**
     * Supplies invalid slug forms
     *
     * @return iterable<array{string}>
     */
    public static function invalidSlugs(): iterable
    {
        yield ['two words'];
        yield ['a--b'];
        yield ["path\x00"];
        yield [str_repeat('a', 81)];
    }

    /**
     * Rejects invalid narrative input
     */
    #[DataProvider('invalidSections')]
    public function testRejectsInvalidContent(string $section): void
    {
        $this->expectException(WayfinderMapInputRejected::class);
        new WayfinderMapContent('Destination', $section);
    }

    /**
     * Supplies malformed, blank and oversized narrative sections
     *
     * @return iterable<array{string}>
     */
    public static function invalidSections(): iterable
    {
        yield [" \r\n "];
        yield ["bad\x00byte"];
        yield ["\xff"];
        yield [str_repeat('x', 16001)];
    }
}
