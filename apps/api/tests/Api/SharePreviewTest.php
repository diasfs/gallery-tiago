<?php

namespace App\Tests\Api;

use App\Entity\Album;
use App\Entity\Location;
use App\Entity\Person;
use App\Entity\Photo;
use App\Entity\Tag;
use App\Enum\AlbumVisibility;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SharePreviewTest extends WebTestCase
{
    private EntityManagerInterface $em;
    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->clearFixtures();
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
        foreach ($this->em->getRepository(Person::class)->findAll() as $person) {
            $this->em->remove($person);
        }
        foreach ($this->em->getRepository(Tag::class)->findAll() as $tag) {
            $this->em->remove($tag);
        }
        foreach ($this->em->getRepository(Location::class)->findAll() as $location) {
            $this->em->remove($location);
        }
        $this->em->flush();
    }

    public function testPhotoSharePreviewReturnsOpenGraphHtmlForCrawlers(): void
    {
        $album = new Album('Trip', 'trip-share');
        $album->setVisibility(AlbumVisibility::Public);
        $this->em->persist($album);
        $photo = new Photo($album, 'originals/aa/share.jpg');
        $photo->setFilename('share.jpg');
        $photo->setTitle('Sunset');
        $photo->setThumbPaths(['1280' => 'converted/ab/thumb.avif']);
        $photo->setWidth(1280);
        $photo->setHeight(960);
        $this->em->persist($photo);
        $this->em->flush();

        $this->client->request(
            'GET',
            '/photos/'.$photo->getId()->toRfc4122(),
            server: ['HTTP_USER_AGENT' => 'facebookexternalhit/1.1'],
        );

        $this->assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('og:title', $html);
        $this->assertStringContainsString('Sunset · Gallery', $html);
        $this->assertStringContainsString('og:image', $html);
        $this->assertStringContainsString('og:image:type', $html);
        $this->assertStringContainsString('image/jpeg', $html);
        $this->assertStringContainsString('/originals/aa/share.jpg', $html);
        $this->assertStringNotContainsString('.avif', $html);
        $this->assertStringContainsString('/trip-share/share.jpg', $html);
    }

    public function testPhotoSharePreviewUsesJpegDownloadWhenOnlyAvifExists(): void
    {
        $album = new Album('Trip', 'trip-avif-only');
        $album->setVisibility(AlbumVisibility::Public);
        $this->em->persist($album);
        $photo = new Photo($album, 'originals/aa/gone.jpg');
        $photo->setFilename('gone.jpg');
        $photo->setTitle('Converted');
        $photo->setOriginalPath(null);
        $photo->setAvifPath('converted/ab/master.avif');
        $photo->setThumbPaths(['1280' => 'converted/ab/thumb.avif']);
        $photo->setWidth(1280);
        $photo->setHeight(960);
        $this->em->persist($photo);
        $this->em->flush();

        $this->client->request(
            'GET',
            '/photos/'.$photo->getId()->toRfc4122(),
            server: ['HTTP_USER_AGENT' => 'WhatsApp/2.23.20.0'],
        );

        $this->assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('image/jpeg', $html);
        $this->assertStringContainsString(
            '/api/photos/'.$photo->getId()->toRfc4122().'/download.jpg',
            $html,
        );
        $this->assertStringNotContainsString('.avif', $html);
    }

    public function testRootPhotoSharePreviewReturnsOpenGraphHtmlForCrawlers(): void
    {
        $album = new Album('Trip', 'trip-root');
        $album->setVisibility(AlbumVisibility::Public);
        $this->em->persist($album);
        $photo = new Photo($album, 'originals/aa/root.jpg');
        $photo->setFilename('root-shot.jpg');
        $photo->setTitle('Root shot');
        $photo->setThumbPaths(['1280' => 'converted/ab/root.avif']);
        $this->em->persist($photo);
        $this->em->flush();

        $this->client->request(
            'GET',
            '/trip-root/root-shot.jpg',
            server: ['HTTP_USER_AGENT' => 'facebookexternalhit/1.1'],
        );

        $this->assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('Root shot · Gallery', $html);
        $this->assertStringContainsString('/trip-root/root-shot.jpg', $html);
    }

    public function testRootAlbumSharePreviewReturnsOpenGraphHtmlForCrawlers(): void
    {
        $album = new Album('Beach', 'beach-root');
        $album->setVisibility(AlbumVisibility::Public);
        $album->setDescription('Sandy days');
        $this->em->persist($album);
        $this->em->flush();

        $this->client->request(
            'GET',
            '/beach-root',
            server: ['HTTP_USER_AGENT' => 'Twitterbot/1.0'],
        );

        $this->assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('<title>Beach</title>', $html);
        $this->assertStringContainsString('Fotos do álbum Beach', $html);
        $this->assertStringNotContainsString('Sandy days', $html);
        $this->assertStringContainsString('/beach-root', $html);
    }

    public function testRootAlbumSharePreviewIncludesTakenAtInDescription(): void
    {
        $album = new Album('Beach', 'beach-dated');
        $album->setVisibility(AlbumVisibility::Public);
        $album->setTakenAt(new \DateTimeImmutable('2024-06-01T00:00:00Z'));
        $this->em->persist($album);
        $this->em->flush();

        $this->client->request(
            'GET',
            '/beach-dated',
            server: ['HTTP_USER_AGENT' => 'Twitterbot/1.0'],
        );

        $this->assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('<title>Beach</title>', $html);
        $this->assertStringContainsString('Fotos do álbum Beach no dia 1 de junho de 2024', $html);
    }

    public function testRootAlbumSharePreviewUsesRangePreposition(): void
    {
        $album = new Album('Beach', 'beach-range');
        $album->setVisibility(AlbumVisibility::Public);
        $album->setTakenAt(new \DateTimeImmutable('2024-06-01T00:00:00Z'));
        $album->setTakenAtEnd(new \DateTimeImmutable('2024-06-05T00:00:00Z'));
        $this->em->persist($album);
        $this->em->flush();

        $this->client->request(
            'GET',
            '/beach-range',
            server: ['HTTP_USER_AGENT' => 'Twitterbot/1.0'],
        );

        $this->assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString(
            'Fotos do álbum Beach de 1 de junho de 2024 a 5 de junho de 2024',
            $html,
        );
    }

    public function testRobotsTxtIsPlainText(): void
    {
        $this->client->request('GET', '/robots.txt', server: ['HTTP_USER_AGENT' => 'Googlebot']);

        $this->assertResponseIsSuccessful();
        $this->assertSame('text/plain; charset=UTF-8', $this->client->getResponse()->headers->get('Content-Type'));
        $body = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('User-agent: *', $body);
        $this->assertStringContainsString('Disallow: /admin', $body);
        $this->assertStringContainsString('Disallow: /api/admin', $body);
        $this->assertStringNotContainsString("Disallow: /api/\n", $body);
        $this->assertStringNotContainsString('<html', $body);
        $this->assertMatchesRegularExpression('#^Sitemap: https?://\S+/sitemap\.xml$#m', $body);
    }

    public function testSitemapListsOnlyPublicContent(): void
    {
        $location = new Location('Paris');
        $this->em->persist($location);
        $public = new Album('Public', 'sitemap-public');
        $public->setVisibility(AlbumVisibility::Public);
        $public->setLocation($location);
        $this->em->persist($public);
        $photo = new Photo($public, 'originals/aa/sitemap.jpg');
        $photo->setFilename('sitemap.jpg');
        $tag = new Tag('Sea', 'sitemap-sea');
        $this->em->persist($tag);
        $photo->addTag($tag);
        $this->em->persist($photo);
        for ($i = 2; $i <= 5; ++$i) {
            $extra = new Photo($public, 'originals/aa/sitemap-'.$i.'.jpg');
            $extra->setFilename('sitemap-'.$i.'.jpg');
            $extra->addTag($tag);
            $this->em->persist($extra);
        }
        $rareTag = new Tag('Rare', 'sitemap-rare');
        $this->em->persist($rareTag);
        $photo->addTag($rareTag);

        $unlisted = new Album('Unlisted', 'sitemap-unlisted');
        $unlisted->setVisibility(AlbumVisibility::Unlisted);
        $this->em->persist($unlisted);
        $hiddenPhoto = new Photo($unlisted, 'originals/aa/hidden.jpg');
        $hiddenPhoto->setFilename('hidden.jpg');
        $hiddenTag = new Tag('Hidden', 'sitemap-hidden');
        $this->em->persist($hiddenTag);
        $hiddenPhoto->addTag($hiddenTag);
        $this->em->persist($hiddenPhoto);
        $this->em->flush();

        $this->client->request('GET', '/sitemap.xml', server: ['HTTP_USER_AGENT' => 'Googlebot']);

        $this->assertResponseIsSuccessful();
        $this->assertSame('application/xml; charset=UTF-8', $this->client->getResponse()->headers->get('Content-Type'));
        $index = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('<sitemapindex', $index);
        $this->assertStringContainsString('/sitemap-pages.xml</loc>', $index);
        $this->assertStringContainsString('/sitemap-photos.xml</loc>', $index);
        $this->assertNotFalse(simplexml_load_string($index));

        $this->client->request('GET', '/sitemap-pages.xml', server: ['HTTP_USER_AGENT' => 'Googlebot']);
        $this->assertResponseIsSuccessful();
        $xml = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('<urlset', $xml);
        $this->assertStringContainsString('/sitemap-public</loc>', $xml);
        $this->assertStringContainsString('/locations/'.$location->getId()->toRfc4122().'</loc>', $xml);
        $this->assertStringContainsString('/tags/sitemap-sea</loc>', $xml);
        $this->assertStringNotContainsString('sitemap-rare', $xml);
        $this->assertStringNotContainsString('sitemap-unlisted', $xml);
        $this->assertStringNotContainsString('sitemap-hidden', $xml);
        $this->assertNotFalse(simplexml_load_string($xml));

        $this->client->request('GET', '/sitemap-photos.xml', server: ['HTTP_USER_AGENT' => 'Googlebot']);
        $this->assertResponseIsSuccessful();
        $photosXml = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('/sitemap-public/sitemap.jpg</loc>', $photosXml);
        $this->assertStringNotContainsString('hidden.jpg', $photosXml);
        $this->assertNotFalse(simplexml_load_string($photosXml));
    }

    public function testGooglebotAlbumRequestRedirectsInsteadOfSharePreview(): void
    {
        $album = new Album('Beach', 'beach-googlebot');
        $album->setVisibility(AlbumVisibility::Public);
        $this->em->persist($album);
        $this->em->flush();

        $this->client->request(
            'GET',
            '/beach-googlebot',
            server: ['HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'],
        );

        $this->assertResponseStatusCodeSame(302);
        $this->assertStringEndsWith('/beach-googlebot', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testUnlistedAlbumSharePreviewIsNoindex(): void
    {
        $album = new Album('Quiet', 'quiet-unlisted');
        $album->setVisibility(AlbumVisibility::Unlisted);
        $this->em->persist($album);
        $this->em->flush();

        $this->client->request(
            'GET',
            '/quiet-unlisted',
            server: ['HTTP_USER_AGENT' => 'Twitterbot/1.0'],
        );

        $this->assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('noindex', $html);
    }

    public function testPhotoSharePreviewUsesForwardedPublicHost(): void
    {
        $album = new Album('Trip', 'trip-share-host');
        $album->setVisibility(AlbumVisibility::Public);
        $this->em->persist($album);
        $photo = new Photo($album, 'originals/aa/share.jpg');
        $photo->setFilename('share.jpg');
        $photo->setTitle('Sunset');
        $photo->setThumbPaths(['1280' => 'converted/ab/thumb.avif']);
        $this->em->persist($photo);
        $this->em->flush();

        $this->client->request(
            'GET',
            '/trip-share-host/share.jpg',
            server: [
                'HTTP_USER_AGENT' => 'facebookexternalhit/1.1',
                'HTTP_X_FORWARDED_HOST' => 'vite.dias.poa.br',
                'HTTP_X_FORWARDED_PROTO' => 'https',
            ],
        );

        $this->assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('https://vite.dias.poa.br/trip-share-host/share.jpg', $html);
        $this->assertStringContainsString(
            'https://vite.dias.poa.br/originals/aa/share.jpg',
            $html,
        );
        $this->assertStringNotContainsString('.avif', $html);
    }

    public function testPhotoSharePreviewRedirectsBrowsersToCanonicalRootUrl(): void
    {
        $album = new Album('Trip', 'trip-share-redirect');
        $album->setVisibility(AlbumVisibility::Public);
        $this->em->persist($album);
        $photo = new Photo($album, 'originals/aa/share.jpg');
        $photo->setFilename('share.jpg');
        $this->em->persist($photo);
        $this->em->flush();

        $this->client->request('GET', '/photos/'.$photo->getId()->toRfc4122());

        $this->assertResponseStatusCodeSame(302);
        $location = (string) $this->client->getResponse()->headers->get('Location');
        $this->assertStringEndsWith('/trip-share-redirect/share.jpg', $location);
    }

    public function testAlbumSharePreviewHidesPrivateAlbums(): void
    {
        $album = new Album('Secret', 'secret-share');
        $album->setVisibility(AlbumVisibility::Private);
        $this->em->persist($album);
        $this->em->flush();

        $this->client->request(
            'GET',
            '/albums/'.$album->getSlug(),
            server: ['HTTP_USER_AGENT' => 'Twitterbot/1.0'],
        );

        $this->assertResponseStatusCodeSame(404);
    }

    public function testRootAlbumSharePreviewHidesReservedSlug(): void
    {
        $this->client->request(
            'GET',
            '/admin',
            server: ['HTTP_USER_AGENT' => 'Twitterbot/1.0'],
        );

        $this->assertResponseStatusCodeSame(404);
    }

    public function testHomeSharePreviewReturnsOpenGraphHtmlForCrawlers(): void
    {
        $this->client->request(
            'GET',
            '/',
            server: ['HTTP_USER_AGENT' => 'WhatsApp/2.0'],
        );

        $this->assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('og:title', $html);
        $this->assertStringContainsString('Galeria de fotos', $html);
        $this->assertMatchesRegularExpression('#og:url" content="https?://[^"]+/"#', $html);
    }

    public function testStaticPageSharePreviewReturnsOpenGraphHtmlForCrawlers(): void
    {
        $this->client->request(
            'GET',
            '/search',
            server: ['HTTP_USER_AGENT' => 'Twitterbot/1.0'],
        );

        $this->assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('Busca · Gallery', $html);
        $this->assertStringContainsString('/search', $html);
    }

    public function testStaticPageSharePreviewRedirectsBrowsers(): void
    {
        $this->client->request('GET', '/map');

        $this->assertResponseStatusCodeSame(302);
        $this->assertStringEndsWith('/map', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testPersonSharePreviewReturnsOpenGraphHtmlForCrawlers(): void
    {
        $album = new Album('Trip', 'person-album');
        $album->setVisibility(AlbumVisibility::Public);
        $this->em->persist($album);
        $photo = new Photo($album, 'originals/aa/person.jpg');
        $photo->setFilename('person.jpg');
        $photo->setTitle('Group');
        $photo->setThumbPaths(['1280' => 'converted/ab/person.avif']);
        $photo->setWidth(1280);
        $photo->setHeight(960);
        $this->em->persist($photo);

        $person = new Person();
        $person->setName('Ana Costa');
        $person->setIsNamed(true);
        $this->em->persist($person);

        $face = new \App\Entity\Face($photo);
        $face->setPerson($person);
        $this->em->persist($face);
        $this->em->flush();

        $this->client->request(
            'GET',
            '/people/'.$person->getId()->toRfc4122(),
            server: ['HTTP_USER_AGENT' => 'facebookexternalhit/1.1'],
        );

        $this->assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('Ana Costa · Gallery', $html);
        $this->assertStringContainsString('og:image', $html);
        $this->assertStringContainsString('/originals/aa/person.jpg', $html);
        $this->assertStringNotContainsString('.avif', $html);
    }

    public function testPersonSharePreviewUsesPaddedFaceCrop(): void
    {
        $person = $this->personWithFace(AlbumVisibility::Public);

        $this->client->request(
            'GET',
            '/people/'.$person->getId()->toRfc4122(),
            server: ['HTTP_USER_AGENT' => 'WhatsApp/2.23'],
        );

        $this->assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('/api/people/'.$person->getId()->toRfc4122().'/share.jpg', $html);
        $this->assertStringNotContainsString('/originals/aa/group.jpg', $html);
    }

    public function testPersonShareJpegIsSquareFaceCrop(): void
    {
        $person = $this->personWithFace(AlbumVisibility::Public, withMaster: true);

        $this->client->request('GET', '/api/people/'.$person->getId()->toRfc4122().'/share.jpg');

        $this->assertResponseIsSuccessful();
        $this->assertSame('image/jpeg', $this->client->getResponse()->headers->get('Content-Type'));
        $size = getimagesizefromstring($this->client->getInternalResponse()->getContent());
        $this->assertSame([600, 600], \array_slice((array) $size, 0, 2));
    }

    public function testPersonShareJpegHidesFaceInPrivateAlbum(): void
    {
        $person = $this->personWithFace(AlbumVisibility::Private, withMaster: true);

        $this->client->request('GET', '/api/people/'.$person->getId()->toRfc4122().'/share.jpg');

        $this->assertResponseStatusCodeSame(404);
    }

    private function personWithFace(AlbumVisibility $visibility, bool $withMaster = false): Person
    {
        $album = new Album('Group', 'person-face-'.$visibility->value);
        $album->setVisibility($visibility);
        $this->em->persist($album);
        $photo = new Photo($album, 'originals/aa/group.jpg');
        $photo->setFilename('group.jpg');
        $this->em->persist($photo);
        $this->em->flush();

        $storage = static::getContainer()->get(\App\Service\MediaStorage::class);
        $avifRelative = $storage->avifMasterPath((string) $photo->getId());
        $photo->setAvifPath($avifRelative);
        if ($withMaster) {
            $storage->ensureDirectoryFor($avifRelative);
            $process = new \Symfony\Component\Process\Process([
                'vips', 'copy', \dirname(__DIR__).'/fixtures/sample.jpg', $storage->absolutePath($avifRelative).'[Q=80]',
            ]);
            $process->run();
            if (!$process->isSuccessful()) {
                self::markTestSkipped('vips is required for face share crops.');
            }
        }

        $person = new Person();
        $person->setName('Bia Lima');
        $person->setIsNamed(true);
        $this->em->persist($person);

        $face = new \App\Entity\Face($photo);
        $face->setPerson($person);
        $face->setX(20.0);
        $face->setY(10.0);
        $face->setWidth(16.0);
        $face->setHeight(20.0);
        $this->em->persist($face);
        $person->setAvatarFace($face);
        $this->em->flush();

        return $person;
    }

    public function testPersonSharePreviewHidesPersonWithoutVisiblePhotos(): void
    {
        $person = new Person();
        $person->setName('Solo');
        $person->setIsNamed(true);
        $this->em->persist($person);
        $this->em->flush();

        $this->client->request(
            'GET',
            '/people/'.$person->getId()->toRfc4122(),
            server: ['HTTP_USER_AGENT' => 'facebookexternalhit/1.1'],
        );

        $this->assertResponseStatusCodeSame(404);
    }

    public function testTagSharePreviewReturnsOpenGraphHtmlForCrawlers(): void
    {
        $album = new Album('Trip', 'tag-album');
        $album->setVisibility(AlbumVisibility::Public);
        $this->em->persist($album);
        $photo = new Photo($album, 'originals/aa/tag.jpg');
        $photo->setFilename('tag.jpg');
        $photo->setTitle('Beach day');
        $photo->setThumbPaths(['1280' => 'converted/ab/tag.avif']);
        $this->em->persist($photo);

        $tag = new Tag('Beach', 'beach');
        $photo->addTag($tag);
        $this->em->persist($tag);
        $this->em->flush();

        $this->client->request(
            'GET',
            '/tags/beach',
            server: ['HTTP_USER_AGENT' => 'Twitterbot/1.0'],
        );

        $this->assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('Beach · Gallery', $html);
        $this->assertStringContainsString('og:image', $html);
    }

    public function testTagSharePreviewHidesTagWithoutVisiblePhotos(): void
    {
        $tag = new Tag('Beach', 'beach-empty');
        $this->em->persist($tag);
        $this->em->flush();

        $this->client->request(
            'GET',
            '/tags/beach-empty',
            server: ['HTTP_USER_AGENT' => 'Twitterbot/1.0'],
        );

        $this->assertResponseStatusCodeSame(404);
    }

    public function testLocationSharePreviewReturnsOpenGraphHtmlForCrawlers(): void
    {
        $location = new Location('Paris');
        $location->setCity('Paris');
        $location->setCountry('França');
        $this->em->persist($location);

        $album = new Album('Trip', 'location-album');
        $album->setVisibility(AlbumVisibility::Public);
        $album->setLocation($location);
        $this->em->persist($album);
        $photo = new Photo($album, 'originals/aa/location.jpg');
        $photo->setFilename('location.jpg');
        $photo->setTitle('Eiffel');
        $photo->setThumbPaths(['1280' => 'converted/ab/location.avif']);
        $this->em->persist($photo);
        $this->em->flush();

        $this->client->request(
            'GET',
            '/locations/'.$location->getId()->toRfc4122(),
            server: ['HTTP_USER_AGENT' => 'WhatsApp/2.0'],
        );

        $this->assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('Paris · Gallery', $html);
        $this->assertStringContainsString('og:image', $html);
    }

    public function testLocationSharePreviewHidesLocationWithoutVisiblePhotos(): void
    {
        $location = new Location('Empty');
        $this->em->persist($location);
        $this->em->flush();

        $this->client->request(
            'GET',
            '/locations/'.$location->getId()->toRfc4122(),
            server: ['HTTP_USER_AGENT' => 'WhatsApp/2.0'],
        );

        $this->assertResponseStatusCodeSame(404);
    }

    public function testSharePreviewRoutesDoNotInterceptApiAlbums(): void
    {
        $this->client->request('GET', '/api/albums');

        $this->assertResponseIsSuccessful();
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('data', $payload);
        $this->assertArrayHasKey('meta', $payload);
    }
}
