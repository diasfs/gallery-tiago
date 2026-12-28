<?php

namespace App\Tests\Api;

use App\Entity\Album;
use App\Entity\AdminUser;
use App\Entity\Photo;
use App\Enum\AlbumPhotoSort;
use App\Enum\AlbumVisibility;
use App\Message\ConvertMediaMessage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class PhotoUploadTest extends WebTestCase
{
    private const ADMIN_EMAIL = 'photo-admin@gallery.test';
    private const ADMIN_PASSWORD = 'correct-horse-battery-staple';

    private EntityManagerInterface $em;
    private KernelBrowser $client;
    private Album $album;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->clearFixtures();
        $this->album = $this->loadFixtures();
        $this->convertTransport()->reset();
    }

    protected function tearDown(): void
    {
        $this->clearFixtures();
        parent::tearDown();
    }

    private function clearFixtures(): void
    {
        foreach ($this->em->getRepository(Photo::class)->findAll() as $photo) {
            $this->em->remove($photo);
        }
        foreach ($this->em->getRepository(Album::class)->findAll() as $album) {
            $this->em->remove($album);
        }
        foreach ($this->em->getRepository(AdminUser::class)->findAll() as $admin) {
            $this->em->remove($admin);
        }
        $this->em->flush();
    }

    private function loadFixtures(): Album
    {
        $album = new Album('Landscapes', 'landscapes-'.uniqid());
        $album->setVisibility(AlbumVisibility::Public);
        $this->em->persist($album);

        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $admin = new AdminUser(self::ADMIN_EMAIL, 'temp');
        $admin->setPassword($hasher->hashPassword($admin, self::ADMIN_PASSWORD));
        $this->em->persist($admin);

        $this->em->flush();

        return $album;
    }

    private function loginAsAdmin(): void
    {
        $this->client->jsonRequest('POST', '/api/admin/login', [
            'email' => self::ADMIN_EMAIL,
            'password' => self::ADMIN_PASSWORD,
        ]);
        $this->assertResponseIsSuccessful();
    }

    private function convertTransport(): InMemoryTransport
    {
        return static::getContainer()->get('messenger.transport.convert');
    }

    /**
     * The framework's file-upload handling (and our own MediaStorage) *moves*
     * the underlying file, so each call must hand out a disposable copy —
     * never a direct reference to the checked-in fixture.
     */
    private function fixtureUpload(string $filename = 'sample.jpg', string $mimeType = 'image/jpeg'): UploadedFile
    {
        $source = \dirname(__DIR__).'/fixtures/sample.jpg';
        $copy = tempnam(sys_get_temp_dir(), 'upload').'.jpg';
        copy($source, $copy);

        return new UploadedFile($copy, $filename, $mimeType, null, true);
    }

    public function testUploadRequiresAuthentication(): void
    {
        $this->client->request('POST', \sprintf('/api/admin/albums/%s/photos', $this->album->getId()), [], [
            'file' => $this->fixtureUpload(),
        ]);

        $this->assertResponseStatusCodeSame(401);
    }

    public function testAdminUploadCreatesPendingPhotoAndDispatchesConvertMessage(): void
    {
        $this->loginAsAdmin();

        $this->client->request('POST', \sprintf('/api/admin/albums/%s/photos', $this->album->getId()), [], [
            'file' => $this->fixtureUpload('holiday-sunset.jpg'),
        ]);

        $this->assertResponseStatusCodeSame(201);
        $data = json_decode((string) $this->client->getResponse()->getContent(), true)['data'];
        $this->assertSame('pending', $data['mediaStatus']);
        $this->assertSame('pending', $data['facesStatus']);
        $this->assertSame('pending', $data['tagsStatus']);
        $this->assertArrayNotHasKey('processingStatus', $data);
        $this->assertSame((string) $this->album->getId(), $data['albumId']);
        $this->assertSame('holiday-sunset', $data['title']);

        $photo = $this->em->getRepository(Photo::class)->find($data['id']);
        $this->assertNotNull($photo);
        $this->assertSame('pending', $photo->getMediaStatus()->value);
        $this->assertSame('pending', $photo->getFacesStatus()->value);
        $this->assertSame('pending', $photo->getTagsStatus()->value);
        $this->assertSame('holiday-sunset', $photo->getTitle());
        $this->assertSame('holiday-sunset.jpg', $photo->getFilename());
        $this->assertNotSame('', $photo->getOriginalPath());
        $this->assertSame(0, $photo->getSortOrder());
        $this->assertSame(0, $data['sortOrder']);

        $sent = $this->convertTransport()->getSent();
        $this->assertCount(1, $sent);
        $envelope = $sent[0]->getMessage();
        $this->assertInstanceOf(ConvertMediaMessage::class, $envelope);
        $this->assertSame((string) $photo->getId(), $envelope->getPhotoId());
    }

    public function testUploadAssignsNextSortOrderAndListIsOrdered(): void
    {
        $this->loginAsAdmin();

        $existing = new Photo($this->album, 'originals/ab/existing.jpg');
        $existing->setSortOrder(5);
        $this->em->persist($existing);
        $this->em->flush();

        $this->client->request('POST', \sprintf('/api/admin/albums/%s/photos', $this->album->getId()), [], [
            'file' => $this->fixtureUpload('next.jpg'),
        ]);
        $this->assertResponseStatusCodeSame(201);
        $uploaded = json_decode((string) $this->client->getResponse()->getContent(), true)['data'];
        $this->assertSame(6, $uploaded['sortOrder']);

        $this->client->request('GET', \sprintf('/api/admin/albums/%s/photos?perPage=100', $this->album->getId()));
        $this->assertResponseIsSuccessful();
        $list = json_decode((string) $this->client->getResponse()->getContent(), true)['data'];
        $this->assertSame([(string) $existing->getId(), $uploaded['id']], array_column($list, 'id'));
        $this->assertSame([5, 6], array_column($list, 'sortOrder'));
    }

    public function testPublicAlbumPhotosSortRecentByCreatedAtDescending(): void
    {
        $older = new Photo($this->album, 'originals/ab/older.jpg');
        $older->setSortOrder(0);
        $newer = new Photo($this->album, 'originals/ab/newer.jpg');
        $newer->setSortOrder(1);
        $this->em->persist($older);
        $this->em->persist($newer);
        $this->em->flush();

        $createdAt = new \ReflectionProperty(Photo::class, 'createdAt');
        $createdAt->setAccessible(true);
        $createdAt->setValue($older, new \DateTimeImmutable('2020-01-01'));
        $createdAt->setValue($newer, new \DateTimeImmutable('2026-01-01'));
        $this->em->flush();

        $this->album->setVisibility(\App\Enum\AlbumVisibility::Public);
        $this->album->setPhotoSort(\App\Enum\AlbumPhotoSort::Upload);
        $this->em->flush();

        $this->client->request('GET', '/api/albums/'.$this->album->getSlug().'/photos?perPage=10');
        $this->assertResponseIsSuccessful();
        $uploadOrder = array_column(
            json_decode((string) $this->client->getResponse()->getContent(), true)['data'],
            'id',
        );
        $this->assertSame([(string) $older->getId(), (string) $newer->getId()], $uploadOrder);

        $this->album->setPhotoSort(\App\Enum\AlbumPhotoSort::Recent);
        $this->em->flush();

        $this->client->request('GET', '/api/albums/'.$this->album->getSlug().'/photos?perPage=10');
        $this->assertResponseIsSuccessful();
        $recentOrder = array_column(
            json_decode((string) $this->client->getResponse()->getContent(), true)['data'],
            'id',
        );
        $this->assertSame([(string) $newer->getId(), (string) $older->getId()], $recentOrder);
    }

    public function testRecentSortReversesWhenCreatedAtMatches(): void
    {
        $first = new Photo($this->album, 'originals/ab/first.jpg');
        $first->setSortOrder(0);
        $last = new Photo($this->album, 'originals/ab/last.jpg');
        $last->setSortOrder(99);
        $this->em->persist($first);
        $this->em->persist($last);
        $this->em->flush();

        $createdAt = new \ReflectionProperty(Photo::class, 'createdAt');
        $createdAt->setAccessible(true);
        $same = new \DateTimeImmutable('2024-06-01 12:00:00');
        $createdAt->setValue($first, $same);
        $createdAt->setValue($last, $same);
        $this->em->flush();

        $this->album->setVisibility(AlbumVisibility::Public);
        $this->album->setPhotoSort(\App\Enum\AlbumPhotoSort::Recent);
        $this->em->flush();

        $this->client->request('GET', '/api/albums/'.$this->album->getSlug().'/photos?perPage=100');
        $this->assertResponseIsSuccessful();
        $ids = array_column(
            json_decode((string) $this->client->getResponse()->getContent(), true)['data'],
            'id',
        );
        $this->assertSame([(string) $last->getId(), (string) $first->getId()], $ids);
    }

    public function testAdminCanReorderAlbumPhotos(): void
    {
        $this->loginAsAdmin();
        $a = new Photo($this->album, 'originals/ab/a.jpg');
        $a->setTitle('A');
        $a->setSortOrder(0);
        $b = new Photo($this->album, 'originals/ab/b.jpg');
        $b->setTitle('B');
        $b->setSortOrder(1);
        $this->em->persist($a);
        $this->em->persist($b);
        $this->em->flush();
        $aId = (string) $a->getId();
        $bId = (string) $b->getId();

        $this->client->jsonRequest(
            'PUT',
            \sprintf('/api/admin/albums/%s/photos/order', $this->album->getId()),
            ['photoIds' => [$bId, $aId]],
        );
        $this->assertResponseIsSuccessful();
        $data = json_decode((string) $this->client->getResponse()->getContent(), true)['data'];
        $this->assertSame([$bId, $aId], array_column($data, 'id'));
        $this->assertSame([0, 1], array_column($data, 'sortOrder'));

        $this->em->clear();
        $this->assertSame(0, $this->em->getRepository(Photo::class)->find($bId)->getSortOrder());
        $this->assertSame(1, $this->em->getRepository(Photo::class)->find($aId)->getSortOrder());
    }

    public function testReorderRejectsIncompletePhotoList(): void
    {
        $this->loginAsAdmin();
        $a = new Photo($this->album, 'originals/ab/a.jpg');
        $b = new Photo($this->album, 'originals/ab/b.jpg');
        $this->em->persist($a);
        $this->em->persist($b);
        $this->em->flush();

        $this->client->jsonRequest(
            'PUT',
            \sprintf('/api/admin/albums/%s/photos/order', $this->album->getId()),
            ['photoIds' => [(string) $a->getId()]],
        );
        $this->assertResponseStatusCodeSame(400);
    }

    public function testUploadRejectsDuplicateFilenameInAlbum(): void
    {
        $this->loginAsAdmin();

        $existing = new Photo($this->album, 'originals/ab/existing.jpg');
        $existing->setFilename('duplicate.jpg');
        $this->em->persist($existing);
        $this->em->flush();

        $this->client->request('POST', \sprintf('/api/admin/albums/%s/photos', $this->album->getId()), [], [
            'file' => $this->fixtureUpload('duplicate.jpg'),
        ]);

        $this->assertResponseStatusCodeSame(409);
        $this->assertCount(0, $this->convertTransport()->getSent());
    }

    public function testUploadRejectsUnsupportedFileType(): void
    {
        $this->loginAsAdmin();

        $textFile = tempnam(sys_get_temp_dir(), 'upload').'.txt';
        file_put_contents($textFile, 'not an image');
        $upload = new UploadedFile($textFile, 'notes.txt', 'text/plain', null, true);

        $this->client->request('POST', \sprintf('/api/admin/albums/%s/photos', $this->album->getId()), [], [
            'file' => $upload,
        ]);

        $this->assertResponseStatusCodeSame(400);
        $this->assertCount(0, $this->convertTransport()->getSent());

        unlink($textFile);
    }

    public function testAdminCanDeletePhoto(): void
    {
        $this->loginAsAdmin();
        $photo = new Photo($this->album, 'originals/ab/photo.jpg');
        $photo->setTitle('to-delete');
        $this->em->persist($photo);
        $this->em->flush();
        $photoId = (string) $photo->getId();

        $this->client->request('DELETE', '/api/admin/photos/'.$photoId);

        $this->assertResponseStatusCodeSame(204);
        $this->em->clear();
        $this->assertNull($this->em->getRepository(Photo::class)->find($photoId));
    }

    public function testAdminCanBulkDeletePhotos(): void
    {
        $this->loginAsAdmin();
        $a = new Photo($this->album, 'originals/ab/a.jpg');
        $b = new Photo($this->album, 'originals/ab/b.jpg');
        $this->em->persist($a);
        $this->em->persist($b);
        $this->em->flush();
        $ids = [(string) $a->getId(), (string) $b->getId()];

        $this->client->jsonRequest('POST', '/api/admin/photos/bulk-delete', ['ids' => $ids]);

        $this->assertResponseStatusCodeSame(204);
        $this->em->clear();
        $this->assertNull($this->em->getRepository(Photo::class)->find($ids[0]));
        $this->assertNull($this->em->getRepository(Photo::class)->find($ids[1]));
    }

    public function testUploadToUnknownAlbumReturns404(): void
    {
        $this->loginAsAdmin();

        $this->client->request('POST', '/api/admin/albums/00000000-0000-0000-0000-000000000000/photos', [], [
            'file' => $this->fixtureUpload(),
        ]);

        $this->assertResponseStatusCodeSame(404);
    }

    public function testUploadWithoutFileReturns400(): void
    {
        $this->loginAsAdmin();

        $this->client->request('POST', \sprintf('/api/admin/albums/%s/photos', $this->album->getId()));

        $this->assertResponseStatusCodeSame(400);
    }
}
