<?php

namespace App\Repository;

use App\Entity\Face;
use App\Entity\Person;
use App\Entity\Photo;
use App\Enum\AlbumVisibility;
use App\Service\VectorLiteral;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Face>
 */
class FaceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Face::class);
    }

    /**
     * Face for the person's link preview: the chosen avatar face when it can
     * be cropped publicly, else the largest face on a non-private photo.
     */
    public function findShareableForPerson(Person $person): ?Face
    {
        if (true === $person->getAvatarFace()?->isShareable()) {
            return $person->getAvatarFace();
        }

        return $this->createQueryBuilder('f')
            ->join('f.photo', 'p')
            ->join('p.album', 'a')
            ->andWhere('f.person = :person')
            ->andWhere('f.deletedAt IS NULL')
            ->andWhere('f.x IS NOT NULL AND f.y IS NOT NULL AND f.width > 0 AND f.height > 0')
            ->andWhere('p.avifPath IS NOT NULL')
            ->andWhere('a.visibility IN (:visibilities)')
            ->setParameter('person', $person->getId(), 'uuid')
            ->setParameter('visibilities', [AlbumVisibility::Public, AlbumVisibility::Unlisted])
            ->orderBy('f.width', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findOneByPhotoAndPerson(Photo $photo, Person $person): ?Face
    {
        return $this->createQueryBuilder('f')
            ->andWhere('f.photo = :photo')
            ->andWhere('f.person = :person')
            ->andWhere('f.deletedAt IS NULL')
            ->setParameter('photo', $photo->getId(), 'uuid')
            ->setParameter('person', $person->getId(), 'uuid')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findOneSoftDeletedByPhotoAndPerson(Photo $photo, Person $person): ?Face
    {
        return $this->createQueryBuilder('f')
            ->andWhere('f.photo = :photo')
            ->andWhere('f.person = :person')
            ->andWhere('f.deletedAt IS NOT NULL')
            ->setParameter('photo', $photo->getId(), 'uuid')
            ->setParameter('person', $person->getId(), 'uuid')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @return Face[] */
    public function findByPhotoAndPerson(Photo $photo, Person $person): array
    {
        return $this->createQueryBuilder('f')
            ->andWhere('f.photo = :photo')
            ->andWhere('f.person = :person')
            ->andWhere('f.deletedAt IS NULL')
            ->setParameter('photo', $photo->getId(), 'uuid')
            ->setParameter('person', $person->getId(), 'uuid')
            ->getQuery()
            ->getResult();
    }

    /** @return Face[] */
    public function findWithCropPathPrefix(string $prefix): array
    {
        return $this->createQueryBuilder('f')
            ->andWhere('f.cropPath LIKE :prefix')
            ->setParameter('prefix', $prefix.'%')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<string> visible photo ids, closest first
     */
    public function findSimilarVisiblePhotoIds(Uuid $photoId, int $limit = 15, float $maxDistance = 0.45): array
    {
        $limit = max(1, min(100, $limit));
        $perFaceLimit = max(50, $limit * 5);
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            <<<SQL
                SELECT ranked.photo_id
                FROM (
                    SELECT p.id::text AS photo_id, MIN(n.dist) AS dist
                    FROM face sf
                    CROSS JOIN LATERAL (
                        SELECT f2.photo_id, (f2.embedding <=> sf.embedding) AS dist
                        FROM face f2
                        WHERE f2.has_embedding = true
                          AND f2.deleted_at IS NULL
                          AND f2.photo_id <> sf.photo_id
                        ORDER BY f2.embedding <=> sf.embedding
                        LIMIT {$perFaceLimit}
                    ) n
                    INNER JOIN photo p ON p.id = n.photo_id
                    INNER JOIN album a ON a.id = p.album_id
                    WHERE sf.photo_id = :photoId
                      AND sf.has_embedding = true
                      AND sf.deleted_at IS NULL
                      AND a.visibility IN ('public', 'unlisted')
                    GROUP BY p.id
                    HAVING MIN(n.dist) <= :maxDistance
                    ORDER BY dist ASC
                    LIMIT {$limit}
                ) ranked
            SQL,
            [
                'photoId' => $photoId->toRfc4122(),
                'maxDistance' => $maxDistance,
            ],
        );

        return array_map(static fn (array $row): string => (string) $row['photo_id'], $rows);
    }

    /**
     * @return list<array{personId: string, isNamed: bool, distance: float, name: ?string, avatarCropPath: ?string, faceCount: int}>
     */
    public function findNearestPeople(array $embedding, int $limit = 20): array
    {
        $limit = max(1, min(100, $limit));
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            <<<SQL
                SELECT
                    person.id::text AS person_id,
                    person.is_named,
                    person.name,
                    COALESCE(person.avatar_path, avatar_face.crop_path, nearest.crop_path) AS avatar_crop_path,
                    nearest.dist,
                    (
                        SELECT COUNT(*)::int
                        FROM face fc
                        WHERE fc.person_id = person.id
                          AND fc.deleted_at IS NULL
                    ) AS face_count
                FROM (
                    SELECT DISTINCT ON (face.person_id)
                        face.person_id,
                        face.crop_path,
                        face.embedding <=> :embedding::vector AS dist
                    FROM face
                    WHERE face.has_embedding = true
                      AND face.deleted_at IS NULL
                      AND face.person_id IS NOT NULL
                    ORDER BY face.person_id, dist ASC
                ) nearest
                INNER JOIN person ON person.id = nearest.person_id
                LEFT JOIN face avatar_face ON avatar_face.id = person.avatar_face_id
                WHERE person.deleted_at IS NULL
                ORDER BY nearest.dist ASC
                LIMIT {$limit}
            SQL,
            ['embedding' => VectorLiteral::format($embedding)],
        );

        return array_map(
            static fn (array $row): array => [
                'personId' => (string) $row['person_id'],
                'isNamed' => (bool) $row['is_named'],
                'distance' => (float) $row['dist'],
                'name' => $row['name'],
                'avatarCropPath' => $row['avatar_crop_path'],
                'faceCount' => (int) $row['face_count'],
            ],
            $rows,
        );
    }

    /** Representative face embedding for a non-trashed person (avatar preferred). */
    public function findRepresentativeEmbedding(Uuid $personId): ?array
    {
        $person = $this->getEntityManager()->find(Person::class, $personId);
        if (null === $person || null !== $person->getDeletedAt()) {
            return null;
        }

        $avatar = $person->getAvatarFace();
        if (null !== $avatar && $avatar->hasEmbedding()) {
            $embedding = $avatar->getEmbedding();
            if (null !== $embedding) {
                return $embedding;
            }
        }

        /** @var Face|null $face */
        $face = $this->createQueryBuilder('f')
            ->andWhere('f.person = :person')
            ->andWhere('f.hasEmbedding = true')
            ->andWhere('f.deletedAt IS NULL')
            ->setParameter('person', $personId, 'uuid')
            ->orderBy('f.confidence', 'DESC')
            ->addOrderBy('f.id', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $face?->getEmbedding();
    }

    /**
     * People similar to $personId (named or unnamed), excluding self and trash.
     *
     * @return list<array{personId: string, isNamed: bool, distance: float, name: ?string, avatarCropPath: ?string, faceCount: int}>
     */
    public function findMergeCandidatesForPerson(Uuid $personId, float $maxDistance, int $limit = 10): array
    {
        $limit = max(1, min(50, $limit));
        $personKey = $personId->toRfc4122();
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            <<<SQL
                WITH rep AS (
                    SELECT f.embedding
                    FROM face f
                    INNER JOIN person p ON p.id = f.person_id
                    WHERE p.id = :personId
                      AND p.deleted_at IS NULL
                      AND f.has_embedding = true
                      AND f.deleted_at IS NULL
                    ORDER BY
                        CASE WHEN f.id = p.avatar_face_id THEN 0 ELSE 1 END,
                        f.confidence DESC NULLS LAST,
                        f.id
                    LIMIT 1
                ),
                nearest AS (
                    SELECT DISTINCT ON (face.person_id)
                        face.person_id,
                        face.crop_path,
                        face.embedding <=> (SELECT embedding FROM rep) AS dist
                    FROM face
                    WHERE face.has_embedding = true
                      AND face.deleted_at IS NULL
                      AND face.person_id IS NOT NULL
                      AND face.person_id <> :personId
                      AND EXISTS (SELECT 1 FROM rep)
                    ORDER BY face.person_id, dist ASC
                )
                SELECT
                    person.id::text AS person_id,
                    person.is_named,
                    person.name,
                    COALESCE(person.avatar_path, avatar_face.crop_path, nearest.crop_path) AS avatar_crop_path,
                    nearest.dist,
                    (
                        SELECT COUNT(*)::int
                        FROM face fc
                        WHERE fc.person_id = person.id
                          AND fc.deleted_at IS NULL
                    ) AS face_count
                FROM nearest
                INNER JOIN person ON person.id = nearest.person_id
                LEFT JOIN face avatar_face ON avatar_face.id = person.avatar_face_id
                WHERE person.deleted_at IS NULL
                  AND nearest.dist <= :maxDistance
                ORDER BY nearest.dist ASC
                LIMIT {$limit}
            SQL,
            [
                'personId' => $personKey,
                'maxDistance' => $maxDistance,
            ],
        );

        return array_map(
            static fn (array $row): array => [
                'personId' => (string) $row['person_id'],
                'isNamed' => (bool) $row['is_named'],
                'distance' => (float) $row['dist'],
                'name' => $row['name'],
                'avatarCropPath' => $row['avatar_crop_path'] ?: null,
                'faceCount' => (int) $row['face_count'],
            ],
            $rows,
        );
    }

    public function countUnnamedClustersWithEmbeddings(): int
    {
        return (int) $this->getEntityManager()->getConnection()->fetchOne(
            <<<SQL
                SELECT COUNT(DISTINCT p.id)::int
                FROM person p
                INNER JOIN face f ON f.person_id = p.id AND f.has_embedding = true AND f.deleted_at IS NULL
                WHERE p.is_named = false
                  AND p.deleted_at IS NULL
            SQL,
        );
    }

    /**
     * @return array{
     *     items: list<array{
     *         sourcePersonId: string,
     *         targetPersonId: string,
     *         distance: float,
     *         faceCountA: int,
     *         faceCountB: int,
     *         sourceAvatarCropPath: ?string,
     *         targetAvatarCropPath: ?string,
     *     }>,
     *     analyzedClusterCount: int,
     *     truncated: bool,
     * }
     */
    public function findUnnamedMergeSuggestions(float $maxDistance, int $limit = 50, int $maxClusters = 500): array
    {
        $limit = max(1, min(200, $limit));
        $maxClusters = max(1, min(5000, $maxClusters));
        $totalClusters = $this->countUnnamedClustersWithEmbeddings();
        $analyzedClusters = min($totalClusters, $maxClusters);
        $truncated = $totalClusters > $maxClusters;

        if (0 === $analyzedClusters) {
            return [
                'items' => [],
                'analyzedClusterCount' => 0,
                'truncated' => false,
            ];
        }

        $connection = $this->getEntityManager()->getConnection();
        $connection->executeStatement("SET LOCAL statement_timeout = '30s'");
        $rows = $connection->fetchAllAssociative(
            <<<SQL
                WITH ranked_clusters AS (
                    SELECT f.person_id, COUNT(*)::int AS face_count
                    FROM face f
                    INNER JOIN person p ON p.id = f.person_id AND p.is_named = false AND p.deleted_at IS NULL
                    WHERE f.has_embedding = true
                      AND f.deleted_at IS NULL
                    GROUP BY f.person_id
                    ORDER BY face_count DESC, f.person_id
                    LIMIT {$maxClusters}
                ),
                reps AS MATERIALIZED (
                    SELECT DISTINCT ON (p.id)
                        p.id AS person_id,
                        f.embedding,
                        COALESCE(p.avatar_path, avatar_face.crop_path, f.crop_path) AS avatar_crop_path,
                        rc.face_count
                    FROM ranked_clusters rc
                    INNER JOIN person p ON p.id = rc.person_id
                    INNER JOIN face f ON f.person_id = p.id AND f.has_embedding = true AND f.deleted_at IS NULL
                    LEFT JOIN face avatar_face ON avatar_face.id = p.avatar_face_id
                    ORDER BY
                        p.id,
                        CASE WHEN f.id = p.avatar_face_id THEN 0 ELSE 1 END,
                        f.confidence DESC NULLS LAST,
                        f.id
                )
                SELECT
                    pairs.person_a::text AS source_person_id,
                    pairs.person_b::text AS target_person_id,
                    pairs.distance,
                    pairs.face_count_a,
                    pairs.face_count_b,
                    source_rep.avatar_crop_path AS source_avatar_crop_path,
                    target_rep.avatar_crop_path AS target_avatar_crop_path
                FROM (
                    SELECT
                        LEAST(r1.person_id, r2.person_id) AS person_a,
                        GREATEST(r1.person_id, r2.person_id) AS person_b,
                        (r1.embedding <=> r2.embedding) AS distance,
                        r1.face_count AS face_count_a,
                        r2.face_count AS face_count_b
                    FROM reps r1
                    INNER JOIN reps r2 ON r2.person_id > r1.person_id
                    WHERE (r1.embedding <=> r2.embedding) <= :maxDistance
                    ORDER BY distance ASC
                    LIMIT {$limit}
                ) pairs
                INNER JOIN reps source_rep ON source_rep.person_id = pairs.person_a
                INNER JOIN reps target_rep ON target_rep.person_id = pairs.person_b
            SQL,
            ['maxDistance' => $maxDistance],
        );

        return [
            'items' => array_map(
                static fn (array $row): array => [
                    'sourcePersonId' => (string) $row['source_person_id'],
                    'targetPersonId' => (string) $row['target_person_id'],
                    'distance' => (float) $row['distance'],
                    'faceCountA' => (int) $row['face_count_a'],
                    'faceCountB' => (int) $row['face_count_b'],
                    'sourceAvatarCropPath' => $row['source_avatar_crop_path'] ?: null,
                    'targetAvatarCropPath' => $row['target_avatar_crop_path'] ?: null,
                ],
                $rows,
            ),
            'analyzedClusterCount' => $analyzedClusters,
            'truncated' => $truncated,
        ];
    }
}
