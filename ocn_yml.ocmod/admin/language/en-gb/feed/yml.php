<?php
// Heading
$_['heading_title']        = 'OCN: YML for Yandex Market and Direct';

// Text
$_['text_extension']       = 'Extensions';
$_['text_success']         = 'Success: You have modified the YML feed! It is built again on the next request.';
$_['text_refreshed']       = 'Success: The saved feed is deleted, the next request builds it from the catalog again!';
$_['text_edit']            = 'Edit YML feed';
$_['text_shop']            = 'Shop';
$_['text_offers']          = 'Products';
$_['text_cache']           = 'Building';
$_['text_store_currency']  = 'Currency of the store';
$_['text_stock_all']       = 'All, out of stock as available="false"';
$_['text_stock_available'] = 'In stock only';
$_['text_minutes']         = 'minutes';

// Entry
$_['entry_store']          = 'Store';
$_['entry_url']            = 'Feed address';
$_['entry_status']         = 'Status';
$_['entry_name']           = 'Name';
$_['entry_company']        = 'Company';
$_['entry_currency']       = 'Currency of prices';
$_['entry_categories']     = 'Categories';
$_['entry_stock']          = 'Products out of stock';
$_['entry_description']    = 'Description';
$_['entry_params']         = 'Attributes';
$_['entry_utm']            = 'Link tags';
$_['entry_cache']          = 'Keep the feed';

// Help
$_['help_store_inherit']   = 'This store has no settings of its own and takes those of the default store. Save to give it its own.';
$_['help_url']             = 'Give this address to Yandex Market (catalog, upload by link) and to Direct (feeds, link to a file). The short address /yml.xml works with SEO URLs on. Build again deletes the saved file, for example after a change of prices.';
$_['help_name']            = 'Short name of the shop for Market. Empty: the name of the store settings.';
$_['help_company']         = 'Full name of the company. Empty: the store owner of the settings.';
$_['help_currency']        = 'Prices are converted at the rate of the store. Market takes rubles, Belarusian rubles, tenge, dollars and euros.';
$_['help_categories']      = 'Products of the ticked categories with their subcategories. Nothing ticked: all products of the store. The category of a product in the feed is the deepest of its categories.';
$_['help_description']     = 'Text without HTML, up to 3000 characters.';
$_['help_params']          = 'Attributes of a product as &lt;param&gt;: Colour, Memory. Market matches them to the characteristics of the category by name.';
$_['help_utm']             = 'Added to the links of products, for example utm_source=market&amp;utm_medium=cpc. Empty: no tags.';
$_['help_cache']           = 'Minutes the saved file is served before a new one is built from the catalog. A large catalog takes a few seconds. 0: build on every request.';

// Button
$_['button_refresh']       = 'Build again';

// Error
$_['error_permission']     = 'Warning: You do not have permission to modify the YML feed!';
$_['error_utm']            = 'Tags are name=value pairs joined by "&", without spaces!';
$_['error_cache']          = 'The time to keep is a whole number of minutes!';

$_['text_ocn_menu'] = 'YML feed';
$_['tab_general'] = 'Settings';
$_['tab_version'] = 'Version';
$_['error_store'] = 'Store not found.';
$_['error_refresh_request'] = 'The request failed.';
