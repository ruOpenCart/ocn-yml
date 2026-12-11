<?php
// Events and default settings of the ocn_yml extension.
// Read by admin/controller/feed/yml.php and by ocn/re/build.php,
// which writes the same rows into the install SQL of the Russian Edition.

// /yml.xml has no file in the store root: the server passes it to index.php as _route_,
// OpenCart finds no SEO URL and opens error/not_found (common/home while SEO URLs are off).
// Before that page the event serves the feed instead.
$_['ocn_yml_events'] = [];

foreach (['error/not_found' => 'not_found', 'common/home' => 'home'] as $trigger => $code) {
	$_['ocn_yml_events'][] = [
		'code'        => 'ocn_yml_route_' . $code,
		'description' => 'Serves the YML feed at /yml.xml, which has no file in the store root.',
		'trigger'     => 'catalog/controller/' . $trigger . '/before',
		'action'      => 'extension/ocn_yml/feed/yml.route',
		'status'      => 1,
		'sort_order'  => 0
	];
}

unset($trigger, $code);

// status: the feed is served; name, company: of the shop, empty for the store name and owner;
// currency: of the prices, empty for the currency of the store; categories: ids whose products
// (with their subcategories) go in, empty for all; stock: all, or available (products out of
// stock are left out); description, params: the description and the attributes of products;
// utm: query added to the links of offers; cache: minutes the file is kept, 0 for no cache.
$_['ocn_yml_settings'] = [
	'feed_yml_status'      => '0',
	'feed_yml_name'        => '',
	'feed_yml_company'     => '',
	'feed_yml_currency'    => '',
	'feed_yml_categories'  => [],
	'feed_yml_stock'       => 'all',
	'feed_yml_description' => '1',
	'feed_yml_params'      => '1',
	'feed_yml_utm'         => '',
	'feed_yml_cache'       => '60'
];
