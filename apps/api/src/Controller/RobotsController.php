<?php

namespace App\Controller;

use App\Service\PublicSiteUrlBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final class RobotsController
{
    public function __construct(
        private readonly PublicSiteUrlBuilder $siteUrls,
    ) {
    }

    #[Route('/robots.txt', name: 'robots_txt', methods: ['GET'], priority: 50)]
    public function __invoke(Request $request): Response
    {
        return new Response(
            "User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /api/admin\n\nSitemap: ".$this->siteUrls->page('sitemap.xml', $request)."\n",
            Response::HTTP_OK,
            ['Content-Type' => 'text/plain; charset=UTF-8'],
        );
    }
}
