<?php
/**
 * Google's "denied" consent default, set in the page itself.
 *
 * The loader (consent.js) sets the same default. This copy is for the page view
 * where the loader cannot be fetched: without any default, Google's tags start
 * with no consent state, set their cookies and measure. When the loader does
 * arrive it sets the same values again, which changes nothing.
 *
 * It covers Google's tags only. Other third-party scripts and embeds are held
 * by the loader, not by this.
 *
 * @package GetConzent_CMP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The inline script for one data layer name.
 *
 * No WordPress calls in here. The values are the loader's own
 * (public/c/consent.js in the Conzent repository; a test compares them), and
 * like the loader it also pushes to `dataLayer` when the site renamed its own.
 * It defines no global: a `gtag` of ours could replace the site's.
 *
 * @param string $data_layer Name from getconzent_cmp_clean_data_layer().
 */
function getconzent_cmp_consent_default_js( string $data_layer ): string {
	$names = '"dataLayer"';
	if ( 'dataLayer' !== $data_layer ) {
		$names = '"' . $data_layer . '",' . $names;
	}
	return '(function(n){function g(){for(var i=0;i<n.length;i++)(window[n[i]]=window[n[i]]||[]).push(arguments)}'
		. 'g("consent","default",{ad_storage:"denied",ad_user_data:"denied",ad_personalization:"denied",analytics_storage:"denied",functionality_storage:"denied",personalization_storage:"denied",security_storage:"granted",wait_for_update:500})'
		. '})([' . $names . ']);';
}

/**
 * A data layer name that is safe inside a script, or `dataLayer`.
 *
 * @param mixed $name What the filter returned.
 */
function getconzent_cmp_clean_data_layer( $name ): string {
	return is_string( $name ) && 1 === preg_match( '/^[A-Za-z_$][A-Za-z0-9_$]*$/D', $name ) ? $name : 'dataLayer';
}
