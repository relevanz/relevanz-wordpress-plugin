<?php

/**
 * WPML support: every WPML language can have its own releva.nz API key, i.e.
 * its own campaign with its own product catalogue. The main API key belongs
 * to the default language and is used for every language without a key.
 *
 * @link       https://releva.nz
 *
 * @package    Relevatracking
 * @subpackage Relevatracking/includes
 */
class Relevatracking_Languages
{
	// array( 'en' => array( 'api_key' => '...', 'client_id' => '...' ) ). Holds
	// only validated keys; the default language never has an entry.
	const OPTION = 'relevatracking_language_keys';

	/**
	 * WPML is active and set up (it has a default language).
	 */
	public static function isWpmlActive()
	{
		return defined('ICL_SITEPRESS_VERSION') && (string)apply_filters('wpml_default_language', null) !== '';
	}

	public static function defaultLanguage()
	{
		return self::isWpmlActive() ? (string)apply_filters('wpml_default_language', null) : '';
	}

	public static function currentLanguage()
	{
		return self::isWpmlActive() ? (string)apply_filters('wpml_current_language', null) : '';
	}

	/**
	 * Active WPML languages other than the default one: code => display name.
	 */
	public static function additionalLanguages()
	{
		if (!self::isWpmlActive()) {
			return array();
		}
		$default = self::defaultLanguage();
		$languages = array();
		foreach ((array)apply_filters('wpml_active_languages', null, array('skip_missing' => 0)) as $code => $language) {
			if ($code === $default) {
				continue;
			}
			$languages[$code] = self::languageName($language, $code);
		}
		return $languages;
	}

	/**
	 * Name of the default language, which uses the main API key.
	 */
	public static function defaultLanguageName()
	{
		$default = self::defaultLanguage();
		$languages = (array)apply_filters('wpml_active_languages', null, array('skip_missing' => 0));
		return self::languageName(isset($languages[$default]) ? $languages[$default] : array(), $default);
	}

	/**
	 * The language's own name ("English", "Deutsch"): WPML's translated name
	 * follows the content language, not the admin language.
	 */
	protected static function languageName($language, $code)
	{
		return isset($language['native_name']) && $language['native_name'] !== '' ? $language['native_name'] : $code;
	}

	/**
	 * Stored language keys (validated), regardless of whether the language is
	 * still active in WPML.
	 */
	public static function keys()
	{
		$keys = get_option(self::OPTION, array());
		return is_array($keys) ? $keys : array();
	}

	/**
	 * The language's own key, or null when it has none (main key applies).
	 */
	public static function keyFor($language)
	{
		if ($language === '' || !self::isWpmlActive()) {
			return null;
		}
		$keys = self::keys();
		if (empty($keys[$language]['api_key']) || empty($keys[$language]['client_id'])) {
			return null;
		}
		return array('api_key' => (string)$keys[$language]['api_key'], 'client_id' => (string)$keys[$language]['client_id']);
	}

	/**
	 * Language whose own key produces the auth hash md5(apikey:client_id),
	 * or null when no language key matches.
	 */
	public static function languageForAuth($auth)
	{
		if (!self::isWpmlActive() || $auth === '') {
			return null;
		}
		foreach (array_keys(self::additionalLanguages()) as $language) {
			$key = self::keyFor($language);
			if ($key && hash_equals(md5($key['api_key'] . ':' . $key['client_id']), $auth)) {
				return $language;
			}
		}
		return null;
	}

	/**
	 * Language of a WooCommerce order (stored by WPML / WooCommerce Multilingual).
	 */
	public static function orderLanguage($order)
	{
		if (!self::isWpmlActive() || !is_object($order) || !method_exists($order, 'get_meta')) {
			return '';
		}
		return (string)$order->get_meta('wpml_language', true);
	}

	/**
	 * Makes the rest of the request run in the given language: product
	 * queries return that language's products, permalinks point to it and,
	 * with WooCommerce Multilingual multi-currency, prices are in the
	 * language's default currency.
	 */
	public static function switchTo($language)
	{
		if ($language === '' || !self::isWpmlActive()) {
			return;
		}
		do_action('wpml_switch_language', $language);

		$currency = self::currencyFor($language);
		if ($currency !== '') {
			add_filter('wcml_client_currency', function () use ($currency) {
				return $currency;
			}, PHP_INT_MAX);
			// WooCommerce caches variation prices (`from`) under a hash that
			// does not include the currency unless WCML adds it.
			add_filter('woocommerce_get_variation_prices_hash', function ($hash) use ($currency) {
				$hash[] = $currency;
				return $hash;
			}, PHP_INT_MAX);
		}
	}

	/**
	 * Default currency WooCommerce Multilingual shows for a language, or ''
	 * when multi-currency is off or the language has no fixed currency.
	 */
	protected static function currencyFor($language)
	{
		if (!defined('WCML_MULTI_CURRENCIES_INDEPENDENT')) {
			return '';
		}
		$settings = get_option('_wcml_settings', array());
		if (!is_array($settings) || !isset($settings['enable_multi_currency']) || (int)$settings['enable_multi_currency'] !== (int)WCML_MULTI_CURRENCIES_INDEPENDENT) {
			return '';
		}
		$currency = isset($settings['default_currencies'][$language]) ? (string)$settings['default_currencies'][$language] : '';
		if ($currency === '' || $currency === '0' || $currency === 'location') {
			return '';
		}
		$base = (string)get_option('woocommerce_currency');
		if ($currency !== $base && empty($settings['currency_options'][$currency])) {
			return '';
		}
		return $currency;
	}
}
