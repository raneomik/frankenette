<?php

declare(strict_types=1);

namespace App\Core;

use Contributte\Translation\Translator;
use Nette\Application\Routers\RouteList;

final class RouterFactory
{
	public static function createRouter(Translator $translator): RouteList
    {
		$router = new RouteList();
		$router
		    ->addRoute('health', 'Health:default')
		    ->addRoute('robots.txt', 'Seo:robots')
		    ->addRoute('sitemap.xml', 'Seo:sitemap')
		    // IndexNow key file (8 to 128 letters, digits or dashes): only the configured key answers
		    ->addRoute('<key [A-Za-z0-9-]{8,128}>.txt', 'Seo:indexNowKey');

        // one URL per language, for search engines: "/fr/...", "/cs/..."; the default language has no prefix
        $locale = \sprintf('[<locale=%s %s>/]', $translator->getDefaultLocale(), implode('|', $translator->getLocalesWhitelist() ?? []));

		$router->addRoute($locale . '<presenter>/<action>[/<id>]', 'Home:default');

		return $router;
	}
}
