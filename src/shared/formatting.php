<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/money-core.php';
require_once __DIR__ . '/civil-date.php';
require_once __DIR__ . '/duration-words.php';

// Date and money helpers.

/**
 * Parses a flexible date or datetime value into a DateTimeImmutable.
 *
 * @param mixed $value           DateTime, timestamp, or date text.
 * @param bool  $force_midnight Whether to zero the time to midnight.
 * @return DateTimeImmutable|null Parsed date, or null when the value is empty or invalid.
 */
function mankai_portal_parse_datetime_flexible( $value, $force_midnight = false ) {
	if ( $value instanceof DateTimeInterface ) {
		$dt = DateTimeImmutable::createFromInterface( $value );
		return $force_midnight ? $dt->setTime( 0, 0, 0 ) : $dt;
	}

	$raw = is_scalar( $value ) ? (string) $value : '';
	$raw = trim( $raw );
	if ( '' === $raw ) {
		return null;
	}

	$tz = wp_timezone();

	// Unix timestamp (seconds).
	if ( preg_match( '/^\d{10,}$/', $raw ) ) {
		$ts = (int) $raw;
		try {
			$dt = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $tz );
			return $force_midnight ? $dt->setTime( 0, 0, 0 ) : $dt;
		} catch ( Exception $e ) {
			// continue
		}
	}

	$s = str_replace( array( '	', "\n", "\r" ), ' ', $raw );
	$s = trim( preg_replace( '/\s+/', ' ', $s ) );

	// Normalize ISO 8601 'T' separator.
	$s = str_replace( 'T', ' ', $s );

	// Strip trailing timezone indicator (we only need local date/time).
	$s = preg_replace( '/(Z|[+\-]\d{2}:?\d{2})$/', '', $s );
	$s = trim( $s );

	$formats = array(
		'Y-m-d',
		'Y-m-d H:i',
		'Y-m-d H:i:s',
		'Y/m/d',
		'Y/m/d H:i',
		'Y/m/d H:i:s',
		'm/d/Y',
		'm/d/Y H:i',
		'm/d/Y H:i:s',
		'n/j/Y',
		'n/j/Y H:i',
		'n/j/Y H:i:s',
	);

	foreach ( $formats as $fmt ) {
		$dt = DateTimeImmutable::createFromFormat( $fmt, $s, $tz );
		if ( $dt instanceof DateTimeImmutable ) {
			$errors = DateTimeImmutable::getLastErrors();
			if ( empty( $errors['warning_count'] ) && empty( $errors['error_count'] ) ) {
				return $force_midnight ? $dt->setTime( 0, 0, 0 ) : $dt;
			}
		}
	}

	$ts = strtotime( $s );
	if ( false !== $ts ) {
		try {
			$dt = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $tz );
			return $force_midnight ? $dt->setTime( 0, 0, 0 ) : $dt;
		} catch ( Exception $e ) {
			return null;
		}
	}

	return null;
}


/**
 * Back-compat function name used throughout the plugin.
 * Returns a DateTimeImmutable (midnight local time) or null.
 *
 * @param string $date_string Date text to parse.
 */
function mankai_portal_parse_date_ymd( $date_string ) {
	return mankai_portal_parse_datetime_flexible( $date_string, true );
}

/**
 * Formats a date with the site date format, on the date's own clock: a payment at 22:46 in New York
 * stays on its day (date_i18n() read the timestamp as UTC and showed the next one).
 *
 * @param DateTimeInterface $dt Date to format.
 * @return string Localized date string.
 */
function mankai_portal_date_i18n( DateTimeInterface $dt ) {
	return (string) mankai_portal_client_date( 'long', $dt->getTimestamp(), $dt->getTimezone() );
}

/**
 * Formats a date and time with the site date and time formats, on the date's own clock.
 *
 * @param DateTimeInterface $dt Date and time to format.
 * @return string Localized date and time string.
 */
function mankai_portal_datetime_i18n( DateTimeInterface $dt ) {
	return (string) mankai_portal_client_date( 'long', $dt->getTimestamp(), $dt->getTimezone() ) . ' ' . mankai_portal_client_date( 'time', $dt->getTimestamp(), $dt->getTimezone() );
}

/**
 * Adds a number of months to a date.
 *
 * @param DateTimeImmutable $dt     Starting date.
 * @param int               $months Months to add. A negative value subtracts.
 * @return DateTimeImmutable Shifted date.
 */
function mankai_portal_add_months( DateTimeImmutable $dt, $months ) {
	$months = (int) $months;
	if ( 0 === $months ) {
		return $dt;
	}

	return $dt->modify( ( $months > 0 ? '+' : '' ) . $months . ' month' );
}

/**
 * Returns the last calendar day of a month.
 *
 * @param int $year  Four-digit year.
 * @param int $month Month number.
 * @return int Day number of the last day in the month.
 */
function mankai_portal_last_day_of_month( $year, $month ) {
	return (int) gmdate( 't', strtotime( sprintf( '%04d-%02d-01 UTC', $year, $month ) ) );
}

//
// ====== MONEY HELPERS ======
// (mankai_portal_to_float / mankai_portal_round_money live in money-core.php)

/**
 * Every currency code this plugin knows, before either launch gate narrows it.
 *
 * Row keys:
 *
 *  - `decimals`  The currency's own real-world minor-unit count (ISO 4217). This is a
 *                fact about the CURRENCY, used for display, rounding and minor-unit
 *                scaling, and it is deliberately NOT bent to suit any one gateway's
 *                quirks. Only a genuinely zero-decimal currency carries 0.
 *
 *                KNOWN GAP, latent while {@see mankai_portal_launch_usd_only()} is on:
 *                PayPal's zero-decimal set is NOT Stripe's. PayPal rejects any
 *                fractional amount for HUF, JPY and TWD, so once HUF and TWD are
 *                reachable a PayPal order or refund in either will fail validation
 *                on the "2500.00" this column implies, while the same string is
 *                correct for Stripe. One shared column cannot serve both gateways;
 *                the PayPal amount builders need a gateway-scoped decimals override
 *                (the analogue of `stripe_whole_units` below) before non-USD PayPal
 *                is switched on. Both launch gates currently pin every gateway
 *                request to USD, so nothing reaches this today.
 *  - `stripe_whole_units`  Optional. Present only for a currency where Stripe requires
 *                the integer minor-unit `amount` to be an exact multiple of 100, i.e.
 *                a whole number of major units. The value names the SCOPE the rule
 *                binds, because it is not the same for every affected currency:
 *                  'payouts' - manual payouts only; charges accept fractional amounts
 *                              (HUF, TWD).
 *                  'charges' - charges too, hence payouts as well (would apply to ISK
 *                              and UGX, which Stripe says must be sent as two-decimal
 *                              values whose decimal part is always `00`; neither is in
 *                              this table yet).
 *                Absent means unconstrained, which is the normal case. Nothing reads
 *                it today: the plugin sends no manual payouts, the only thing the
 *                HUF / TWD rule binds (its unused reader went in sweep 4).
 *
 * Verified against Stripe's "Supported currencies" documentation (docs.stripe.com/currencies,
 * sections "Zero-decimal currencies" and "Special cases"). Stripe's zero-decimal set is
 * BIF, CLP, DJF, GNF, JPY, KMF, KRW, MGA, PYG, RWF, VND, VUV, XAF, XOF and XPF; of those,
 * JPY, KRW, CLP and VND appear here. HUF and TWD are NOT zero-decimal - Stripe documents
 * them as special cases that "you can charge two-decimal amounts", with the
 * divisible-by-100 rule applying to manual payouts - and IDR is a plain two-decimal
 * currency with no special handling at all. All three were wrongly marked 0 here, which
 * under-charged them by 100x; see {@see mankai_portal_stripe_amount_to_minor_units()}.
 *
 * @return array<string, array<string, mixed>> Keyed by uppercase ISO code.
 */
function mankai_portal_get_all_known_currencies() {
	static $all = null;
	if ( null === $all ) {
		$all = array(
			'USD' => array(
				'name'     => __( 'US Dollar', 'mankai-crm' ),
				'symbol'   => '$',
				'decimals' => 2,
			),
			'EUR' => array(
				'name'     => __( 'Euro', 'mankai-crm' ),
				'symbol'   => '€',
				'decimals' => 2,
			),
			'GBP' => array(
				'name'     => __( 'British Pound', 'mankai-crm' ),
				'symbol'   => '£',
				'decimals' => 2,
			),
			'CAD' => array(
				'name'     => __( 'Canadian Dollar', 'mankai-crm' ),
				'symbol'   => 'CA$',
				'decimals' => 2,
			),
			'AUD' => array(
				'name'     => __( 'Australian Dollar', 'mankai-crm' ),
				'symbol'   => 'A$',
				'decimals' => 2,
			),
			'NZD' => array(
				'name'     => __( 'New Zealand Dollar', 'mankai-crm' ),
				'symbol'   => 'NZ$',
				'decimals' => 2,
			),
			'CHF' => array(
				'name'     => __( 'Swiss Franc', 'mankai-crm' ),
				'symbol'   => 'CHF',
				'decimals' => 2,
			),
			'JPY' => array(
				'name'     => __( 'Japanese Yen', 'mankai-crm' ),
				'symbol'   => '¥',
				'decimals' => 0,
			),
			'CNY' => array(
				'name'     => __( 'Chinese Yuan', 'mankai-crm' ),
				'symbol'   => '¥',
				'decimals' => 2,
			),
			'INR' => array(
				'name'     => __( 'Indian Rupee', 'mankai-crm' ),
				'symbol'   => '₹',
				'decimals' => 2,
			),
			'MXN' => array(
				'name'     => __( 'Mexican Peso', 'mankai-crm' ),
				'symbol'   => 'MX$',
				'decimals' => 2,
			),
			'BRL' => array(
				'name'     => __( 'Brazilian Real', 'mankai-crm' ),
				'symbol'   => 'R$',
				'decimals' => 2,
			),
			'ZAR' => array(
				'name'     => __( 'South African Rand', 'mankai-crm' ),
				'symbol'   => 'R',
				'decimals' => 2,
			),
			'SEK' => array(
				'name'     => __( 'Swedish Krona', 'mankai-crm' ),
				'symbol'   => 'kr',
				'decimals' => 2,
			),
			'NOK' => array(
				'name'     => __( 'Norwegian Krone', 'mankai-crm' ),
				'symbol'   => 'kr',
				'decimals' => 2,
			),
			'DKK' => array(
				'name'     => __( 'Danish Krone', 'mankai-crm' ),
				'symbol'   => 'kr',
				'decimals' => 2,
			),
			'PLN' => array(
				'name'     => __( 'Polish Zloty', 'mankai-crm' ),
				'symbol'   => 'zł',
				'decimals' => 2,
			),
			'CZK' => array(
				'name'     => __( 'Czech Koruna', 'mankai-crm' ),
				'symbol'   => 'Kč',
				'decimals' => 2,
			),
			'HUF' => array(
				'name'               => __( 'Hungarian Forint', 'mankai-crm' ),
				'symbol'             => 'Ft',
				'decimals'           => 2,
				'stripe_whole_units' => 'payouts',
			),
			'ILS' => array(
				'name'     => __( 'Israeli Shekel', 'mankai-crm' ),
				'symbol'   => '₪',
				'decimals' => 2,
			),
			'SGD' => array(
				'name'     => __( 'Singapore Dollar', 'mankai-crm' ),
				'symbol'   => 'S$',
				'decimals' => 2,
			),
			'HKD' => array(
				'name'     => __( 'Hong Kong Dollar', 'mankai-crm' ),
				'symbol'   => 'HK$',
				'decimals' => 2,
			),
			'TWD' => array(
				'name'               => __( 'Taiwan Dollar', 'mankai-crm' ),
				'symbol'             => 'NT$',
				'decimals'           => 2,
				'stripe_whole_units' => 'payouts',
			),
			'THB' => array(
				'name'     => __( 'Thai Baht', 'mankai-crm' ),
				'symbol'   => '฿',
				'decimals' => 2,
			),
			'PHP' => array(
				'name'     => __( 'Philippine Peso', 'mankai-crm' ),
				'symbol'   => '₱',
				'decimals' => 2,
			),
			'MYR' => array(
				'name'     => __( 'Malaysian Ringgit', 'mankai-crm' ),
				'symbol'   => 'RM',
				'decimals' => 2,
			),
			'KRW' => array(
				'name'     => __( 'South Korean Won', 'mankai-crm' ),
				'symbol'   => '₩',
				'decimals' => 0,
			),
			'AED' => array(
				'name'     => __( 'UAE Dirham', 'mankai-crm' ),
				'symbol'   => 'د.إ',
				'decimals' => 2,
			),
			'SAR' => array(
				'name'     => __( 'Saudi Riyal', 'mankai-crm' ),
				'symbol'   => '﷼',
				'decimals' => 2,
			),
			'TRY' => array(
				'name'     => __( 'Turkish Lira', 'mankai-crm' ),
				'symbol'   => '₺',
				'decimals' => 2,
			),
			'RON' => array(
				'name'     => __( 'Romanian Leu', 'mankai-crm' ),
				'symbol'   => 'lei',
				'decimals' => 2,
			),
			'BGN' => array(
				'name'     => __( 'Bulgarian Lev', 'mankai-crm' ),
				'symbol'   => 'лв',
				'decimals' => 2,
			),
			'HRK' => array(
				'name'     => __( 'Croatian Kuna', 'mankai-crm' ),
				'symbol'   => 'kn',
				'decimals' => 2,
			),
			'COP' => array(
				'name'     => __( 'Colombian Peso', 'mankai-crm' ),
				'symbol'   => 'COL$',
				'decimals' => 2,
			),
			'ARS' => array(
				'name'     => __( 'Argentine Peso', 'mankai-crm' ),
				'symbol'   => 'AR$',
				'decimals' => 2,
			),
			'CLP' => array(
				'name'     => __( 'Chilean Peso', 'mankai-crm' ),
				'symbol'   => 'CL$',
				'decimals' => 0,
			),
			'PEN' => array(
				'name'     => __( 'Peruvian Sol', 'mankai-crm' ),
				'symbol'   => 'S/',
				'decimals' => 2,
			),
			'EGP' => array(
				'name'     => __( 'Egyptian Pound', 'mankai-crm' ),
				'symbol'   => 'E£',
				'decimals' => 2,
			),
			'NGN' => array(
				'name'     => __( 'Nigerian Naira', 'mankai-crm' ),
				'symbol'   => '₦',
				'decimals' => 2,
			),
			'KES' => array(
				'name'     => __( 'Kenyan Shilling', 'mankai-crm' ),
				'symbol'   => 'KSh',
				'decimals' => 2,
			),
			'GHS' => array(
				'name'     => __( 'Ghanaian Cedi', 'mankai-crm' ),
				'symbol'   => 'GH₵',
				'decimals' => 2,
			),
			'PKR' => array(
				'name'     => __( 'Pakistani Rupee', 'mankai-crm' ),
				'symbol'   => '₨',
				'decimals' => 2,
			),
			'BDT' => array(
				'name'     => __( 'Bangladeshi Taka', 'mankai-crm' ),
				'symbol'   => '৳',
				'decimals' => 2,
			),
			'VND' => array(
				'name'     => __( 'Vietnamese Dong', 'mankai-crm' ),
				'symbol'   => '₫',
				'decimals' => 0,
			),
			'IDR' => array(
				'name'     => __( 'Indonesian Rupiah', 'mankai-crm' ),
				'symbol'   => 'Rp',
				'decimals' => 2,
			),
			'UAH' => array(
				'name'     => __( 'Ukrainian Hryvnia', 'mankai-crm' ),
				'symbol'   => '₴',
				'decimals' => 2,
			),
			'RUB' => array(
				'name'     => __( 'Russian Ruble', 'mankai-crm' ),
				'symbol'   => '₽',
				'decimals' => 2,
			),
		);
	}
	return $all;
}

/**
 * Currency codes a stored `currency` value may legitimately hold.
 *
 * The full table narrowed by the curated launch allowlist
 * ({@see mankai_portal_launch_2_decimal_currencies_only()}) but NOT by the USD-only lock.
 * The two flags gate different things: the allowlist is a correctness gate (this
 * codebase mis-converts zero and three decimal minor units, so such a code must never
 * be persisted), while {@see mankai_portal_launch_usd_only()} is a site policy on what
 * a site may *offer* for new transactions. Persistence-layer validation answers to the
 * first only - see {@see mankai_portal_sanitize_currency_meta()}.
 *
 * @return array<string, array<string, mixed>> Keyed by uppercase ISO code.
 */
function mankai_portal_get_storable_currencies() {
	$all = mankai_portal_get_all_known_currencies();
	if ( function_exists( 'mankai_portal_launch_2_decimal_currencies_only' ) && mankai_portal_launch_2_decimal_currencies_only() ) {
		$two_decimal = array();
		foreach ( $all as $code => $row ) {
			if ( 2 === (int) ( $row['decimals'] ?? 2 ) ) {
				$two_decimal[ $code ] = $row;
			}
		}
		return $two_decimal;
	}
	return $all;
}

/**
 * Currency codes a site may currently choose from (selects, setup wizard, validation sets).
 *
 * {@see mankai_portal_get_storable_currencies()} narrowed further to USD alone while the
 * commercial launch lock {@see mankai_portal_launch_usd_only()} is on.
 *
 * @return array<string, array<string, mixed>> Keyed by uppercase ISO code.
 */
function mankai_portal_get_supported_currencies() {
	$enabled = mankai_portal_get_storable_currencies();
	if ( function_exists( 'mankai_portal_launch_usd_only' ) && mankai_portal_launch_usd_only() ) {
		return isset( $enabled['USD'] ) ? array( 'USD' => $enabled['USD'] ) : array();
	}
	return $enabled;
}

/**
 * Returns the symbol for a currency code.
 *
 * @param string $code Currency code. Empty uses the site default.
 * @return string Currency symbol, or the code when it is unknown.
 */
function mankai_portal_get_currency_symbol( $code = '' ) {
	if ( ! $code ) {
		$code = function_exists( 'mankai_portal_get_default_currency' ) ? mankai_portal_get_default_currency() : 'USD';
	}
	$code       = strtoupper( $code );
	$currencies = mankai_portal_get_supported_currencies();
	return isset( $currencies[ $code ] ) ? $currencies[ $code ]['symbol'] : $code;
}

/**
 * Returns the minor-unit count for a currency code.
 *
 * @param string $code Currency code.
 * @return int Decimal places, or 2 when the code is unknown.
 */
function mankai_portal_get_currency_decimals( $code = 'USD' ) {
	$code       = strtoupper( $code );
	$currencies = mankai_portal_get_supported_currencies();
	return isset( $currencies[ $code ] ) ? $currencies[ $code ]['decimals'] : 2;
}

/**
 * The site's own currency, memoised for the request.
 *
 * @param bool $bust_cache Re-read the option instead of answering from the cache.
 *                         Mirrors mankai_portal_get_portal_foundation_settings(), which
 *                         caches the same option the same way; prefer the named
 *                         {@see mankai_portal_reset_default_currency_cache()} at call
 *                         sites, so the intent reads as invalidation.
 * @return string Uppercase ISO code.
 */
function mankai_portal_get_default_currency( $bust_cache = false ) {
	static $cached = null;
	if ( $bust_cache ) {
		$cached = null;
	}
	if ( null !== $cached ) {
		return $cached;
	}
	// When launch lock is on, always USD (ignores stale option; matches mankai_portal_sanitize_portal_foundation_settings).
	if ( function_exists( 'mankai_portal_launch_usd_only' ) && mankai_portal_launch_usd_only() ) {
		$cached = 'USD';
		return $cached;
	}
	$opt_key = defined( 'MANKAI_PORTAL_OPT_PORTAL_FOUNDATION' ) ? MANKAI_PORTAL_OPT_PORTAL_FOUNDATION : 'mankai_portal_portal_foundation_settings';
	$pf      = get_option( $opt_key, array() );
	$code    = is_array( $pf ) ? sanitize_text_field( (string) ( $pf['currency'] ?? '' ) ) : '';
	$cached  = $code ? strtoupper( $code ) : 'USD';
	return $cached;
}

/**
 * Drop the memoised site currency so the next read sees a just-saved option.
 *
 * Called from mankai_portal_invalidate_foundation_option_cache(), which every settings
 * save path already goes through. Without this, the request that *changes* the site
 * currency kept formatting every amount in the old one for the rest of its own
 * lifetime - so the settings page re-rendered after the save, and any email or
 * redirect target built in that same request, showed the previous currency. Only
 * that one request was affected (a static resets per request), which is exactly what
 * made it easy to miss.
 *
 * Named after mankai_admin_portal_reset_workspace_registry_cache(), the same pattern for
 * the workspace registry.
 *
 * @return void
 */
function mankai_portal_reset_default_currency_cache() {
	mankai_portal_get_default_currency( true );
}

/**
 * Canonical value for post meta key `currency` on save (forged POST, gateways, etc.).
 *
 * Validates against {@see mankai_portal_get_storable_currencies()} - the curated allowlist
 * WITHOUT the USD-only lock applied - so a value that is already a valid, storable code
 * is returned verbatim even while {@see mankai_portal_launch_usd_only()} is on. That lock's
 * job is to stop *new* non-USD transactions being initiated, which is enforced in the
 * business logic that creates them (checkout/booking), and its own docblock promises
 * existing option/post meta "stay as stored". This function used to return 'USD' for any
 * input whenever the lock was on, which silently relabelled a legitimately non-USD
 * invoice the moment any unrelated routine re-saved the very same value it already had.
 *
 * An unrecognised code is still coerced to the site default (something must be stored),
 * but the coercion is now logged rather than silent, so a real gap in the currency table
 * (a valid ISO code simply not listed) leaves a trace instead of vanishing.
 *
 * @param mixed $code Raw currency code.
 * @return string Uppercase ISO code from the storable set, or the site default.
 */
function mankai_portal_sanitize_currency_meta( $code ) {
	$code = is_scalar( $code ) ? strtoupper( trim( sanitize_text_field( (string) $code ) ) ) : '';
	if ( '' === $code ) {
		return mankai_portal_get_default_currency();
	}
	$storable = mankai_portal_get_storable_currencies();
	if ( isset( $storable[ $code ] ) ) {
		return $code;
	}
	$default = mankai_portal_get_default_currency();
	mankai_log(
		sprintf(
			"Mankai CRM: unsupported currency code '%1\$s' coerced to default '%2\$s' - check if this should be added to the supported list.",
			$code,
			$default
		)
	);
	return $default;
}

/**
 * Runs on WordPress {@see sanitize_meta()} for post meta `mankai_currency` (all add/update paths).
 *
 * @param mixed  $meta_value   Raw value.
 * @param string $meta_key     Meta key.
 * @param string $object_type  e.g. post.
 * @return mixed
 */
function mankai_portal_filter_sanitize_post_meta_currency( $meta_value, $meta_key, $object_type ) {
	if ( 'mankai_currency' !== $meta_key || 'post' !== $object_type ) {
		return $meta_value;
	}
	return mankai_portal_sanitize_currency_meta( $meta_value );
}

add_filter( 'sanitize_post_meta_mankai_currency', 'mankai_portal_filter_sanitize_post_meta_currency', 10, 3 );

/**
 * Currency code for admin UI formatting (lists, sidebars, modals) under launch USD-only lock.
 *
 * @param string $code Resolved entity/payment currency or empty to fall back to default.
 * @return string
 */
function mankai_portal_admin_effective_display_currency( $code ) {
	if ( function_exists( 'mankai_portal_launch_usd_only' ) && mankai_portal_launch_usd_only() ) {
		return 'USD';
	}
	$code = is_string( $code ) ? strtoupper( trim( $code ) ) : '';
	if ( '' === $code ) {
		return mankai_portal_get_default_currency();
	}
	return $code;
}

/**
 * Lowercase ISO code for Stripe API requests (pinned to usd under USD-only lock).
 *
 * @param string $code Any-case currency code.
 * @return string
 */
function mankai_portal_gateway_stripe_currency_lower( $code = '' ) {
	$raw = is_string( $code ) ? strtolower( trim( sanitize_text_field( $code ) ) ) : '';
	if ( function_exists( 'mankai_portal_launch_usd_only' ) && mankai_portal_launch_usd_only() ) {
		if ( '' !== $raw && 'usd' !== $raw ) {
			mankai_log(
				sprintf(
					'Mankai CRM: Stripe gateway currency coerced from %s to usd (USD-only lock).',
					$raw
				)
			);
		}
		return 'usd';
	}
	return '' !== $raw ? $raw : 'usd';
}

/**
 * PayPal REST currency_code (uppercase; pinned to USD under USD-only lock).
 *
 * @param string $code Any-case currency code.
 * @return string
 */
function mankai_portal_gateway_paypal_currency_code( $code = '' ) {
	$raw = is_string( $code ) ? strtoupper( trim( sanitize_text_field( $code ) ) ) : '';
	if ( function_exists( 'mankai_portal_launch_usd_only' ) && mankai_portal_launch_usd_only() ) {
		if ( '' !== $raw && 'USD' !== $raw ) {
			mankai_log(
				sprintf(
					'Mankai CRM: PayPal gateway currency coerced from %s to USD (USD-only lock).',
					$raw
				)
			);
		}
		return 'USD';
	}
	if ( '' === $raw ) {
		return mankai_portal_get_default_currency();
	}
	return $raw;
}

/**
 * Currencies PayPal Checkout accepts as a transaction currency.
 *
 * PayPal rejects any other currency_code with CURRENCY_NOT_SUPPORTED at order
 * creation, so a studio whose site currency is outside this list can never take
 * a PayPal payment - check before reserving a slot or reporting a generic error.
 *
 * @see https://developer.paypal.com/api/rest/reference/currency-codes/
 * @param string $code ISO code.
 * @return bool
 */
function mankai_portal_gateway_paypal_currency_supported( $code ) {
	$code = strtoupper( trim( (string) $code ) );
	$list = apply_filters(
		'mankai_portal_paypal_supported_currencies',
		array( 'AUD', 'BRL', 'CAD', 'CNY', 'CZK', 'DKK', 'EUR', 'HKD', 'HUF', 'ILS', 'JPY', 'MYR', 'MXN', 'TWD', 'NZD', 'NOK', 'PHP', 'PLN', 'GBP', 'SGD', 'SEK', 'CHF', 'THB', 'USD' )
	);
	return '' !== $code && in_array( $code, (array) $list, true );
}

/**
 * Checks whether a currency symbol should be separated from the amount by a space.
 *
 * @param string $symbol Currency symbol.
 * @return bool True when the symbol should be followed by a space.
 */
function mankai_portal_currency_symbol_needs_space( $symbol ) {
	if ( preg_match( '/[\$£¢₵]$/u', $symbol ) ) {
		return false;
	}
	return mb_strlen( $symbol ) > 2 || preg_match( '/[a-zA-Z]/', $symbol );
}

/**
 * Formats an amount as HTML with the currency symbol.
 *
 * @param float  $amount   Amount to format.
 * @param string $currency Currency code. Empty uses the site default.
 * @return string HTML span for the amount.
 */
function mankai_portal_format_money( $amount, $currency = '' ) {
	$parts = mankai_portal_format_money_parts( $amount, $currency );
	if ( ! empty( $parts['after'] ) ) {
		// The language puts the symbol after the figure ("1.234,56 €"): the symbol stays bold.
		return '<span class="cp-money">' . esc_html( $parts['number'] ) . '<strong>' . esc_html( $parts['unit'] ) . '</strong></span>';
	}
	return '<span class="cp-money"><strong>' . esc_html( $parts['symbol'] ) . '</strong>' . esc_html( $parts['figure'] ) . '</span>';
}

/**
 * The two parts mankai_portal_format_money() prints: the currency symbol (in bold) and the figure after it (with the
 * space some symbols take), as text. The browser-drawn screens draw the same markup from these.
 *
 * @param float  $amount   Amount to format.
 * @param string $currency Currency code. Empty uses the site default.
 * A language that writes the symbol after the figure ("1.234,56 €", money-locale.php) gets an empty `symbol` and the
 * whole text in `figure`, so a screen that prints `symbol` then `figure` still reads right; `after` is then true and
 * `unit` and `number` hold the two halves for markup that bolds the symbol.
 *
 * @return array{symbol:string,figure:string,after:bool,unit:string,number:string}
 */
function mankai_portal_format_money_parts( $amount, $currency = '' ) {
	$currency = $currency ? strtoupper( $currency ) : mankai_portal_get_default_currency();
	$decimals = mankai_portal_get_currency_decimals( $currency );
	$amount   = round( mankai_portal_round_money( $amount ), $decimals );
	$symbol   = mankai_portal_get_currency_symbol( $currency );
	$text     = mankai_portal_money_text_parts( $amount, $symbol, $decimals );
	if ( $text['after'] ) {
		return array(
			'symbol' => '',
			'figure' => $text['figure'] . $text['space'] . $text['symbol'],
			'after'  => true,
			'unit'   => $text['space'] . $text['symbol'],
			'number' => $text['figure'],
		);
	}
	return array(
		'symbol' => (string) $symbol,
		'figure' => $text['space'] . $text['figure'],
		'after'  => false,
		'unit'   => (string) $symbol,
		'number' => $text['figure'],
	);
}

/**
 * Formats an amount as plain text with the currency symbol.
 *
 * @param float  $amount   Amount to format.
 * @param string $currency Currency code. Empty uses the site default.
 * @return string Plain-text amount.
 */
function mankai_portal_format_money_plain( $amount, $currency = '' ) {
	$currency = $currency ? strtoupper( $currency ) : mankai_portal_get_default_currency();
	$decimals = mankai_portal_get_currency_decimals( $currency );
	$amount   = round( mankai_portal_round_money( $amount ), $decimals );
	$symbol   = mankai_portal_get_currency_symbol( $currency );
	return mankai_portal_money_text( $amount, $symbol, $decimals );
}

/**
 * Explanatory copy for admin UI when {@see mankai_portal_launch_usd_only()} is on.
 *
 * @return string
 */
/**
 * Visually disable launch-locked currency controls across wp-admin (select/input).
 */
function mankai_portal_enqueue_launch_locked_currency_admin_styles() {
	if ( ! is_admin() || ! function_exists( 'mankai_portal_launch_usd_only' ) || ! mankai_portal_launch_usd_only() ) {
		return;
	}
	$css = '
select.cp-currency-control--locked,input.cp-currency-control--locked,textarea.cp-currency-control--locked{
	opacity:0.78;
	cursor:not-allowed !important;
	background:#f4f4f5 !important;
	background-color:#f4f4f5 !important;
	color:#52525b !important;
	border-color:#d4d4d8 !important;
	box-shadow:none !important;
}
select.cp-currency-control--locked:focus,input.cp-currency-control--locked:focus,textarea.cp-currency-control--locked:focus{
	outline:none !important;
	border-color:#d4d4d8 !important;
	box-shadow:none !important;
}
select.cp-currency-control--locked{
	-webkit-appearance:none;
	-moz-appearance:none;
	appearance:none;
}
';
	wp_register_style( 'mankai-portal-launch-currency-ui', false, array(), defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1' );
	wp_enqueue_style( 'mankai-portal-launch-currency-ui' );
	wp_add_inline_style( 'mankai-portal-launch-currency-ui', $css );
}
add_action( 'admin_enqueue_scripts', 'mankai_portal_enqueue_launch_locked_currency_admin_styles', 5 );

/**
 * Replace em dashes and en dashes with a hyphen.
 *
 * @param mixed $text Raw text.
 * @return string
 */
function mankai_portal_replace_em_dashes( $text ) {
	$text = (string) $text;
	$text = str_replace( array( '&mdash;', '&#8212;', '&#x2014;', '&#X2014;' ), '-', $text );
	$text = str_replace( array( '&ndash;', '&#8211;', '&#x2013;', '&#X2013;' ), '-', $text );
	return str_replace( array( '—', '–' ), '-', $text );
}

/**
 * Keep titles and content free of long dashes on save, while the WordPress changes switch is on.
 *
 * @param array<string, mixed> $data Post data.
 * @return array<string, mixed>
 */
function mankai_portal_replace_em_dashes_in_post_data( $data ) {
	if ( ! is_array( $data ) || ! mankai_portal_wp_changes_enabled() ) {
		return $data;
	}
	if ( isset( $data['post_title'] ) ) {
		$data['post_title'] = mankai_portal_replace_em_dashes( $data['post_title'] );
	}
	if ( isset( $data['post_content'] ) ) {
		$data['post_content'] = mankai_portal_replace_em_dashes( $data['post_content'] );
	}
	if ( isset( $data['post_excerpt'] ) ) {
		$data['post_excerpt'] = mankai_portal_replace_em_dashes( $data['post_excerpt'] );
	}
	return $data;
}

/**
 * A title with its long dashes turned into hyphens, while the WordPress changes switch is on.
 *
 * @param mixed $title Title text.
 * @return mixed
 */
function mankai_portal_replace_em_dashes_in_title( $title ) {
	if ( ! is_string( $title ) ) {
		return $title;
	}
	return wp_kses_post( mankai_portal_wp_changes_enabled() ? mankai_portal_replace_em_dashes( $title ) : $title ); // A post title may hold the few tags a title can; core prints it as it is returned.
}

/**
 * Strip long dashes from the admin screen's title, while the WordPress changes switch is on. The admin header
 * prints it through esc_html(), so it comes back as plain text.
 *
 * @param mixed $title Admin title text.
 * @return mixed
 */
function mankai_portal_replace_em_dashes_in_admin_title( $title ) {
	if ( ! is_string( $title ) ) {
		return $title;
	}
	return wp_strip_all_tags( mankai_portal_wp_changes_enabled() ? mankai_portal_replace_em_dashes( $title ) : $title );
}

/**
 * Strip long dashes from document-title parts (site name, page title, tagline), while the WordPress changes
 * switch is on.
 *
 * @param mixed $parts Title parts.
 * @return mixed
 */
function mankai_portal_replace_em_dashes_in_title_parts( $parts ) {
	if ( ! is_array( $parts ) ) {
		return $parts;
	}
	$replace = mankai_portal_wp_changes_enabled();
	foreach ( $parts as $key => $value ) {
		if ( is_string( $value ) ) {
			$parts[ $key ] = wp_strip_all_tags( $replace ? mankai_portal_replace_em_dashes( $value ) : $value ); // wp_get_document_title() escapes the parts, so they come back as plain text.
		}
	}
	return $parts;
}

add_filter( 'the_title', 'mankai_portal_replace_em_dashes_in_title', 9 );
add_filter( 'admin_title', 'mankai_portal_replace_em_dashes_in_admin_title', 9 );
add_filter( 'document_title_parts', 'mankai_portal_replace_em_dashes_in_title_parts', 9 );
add_filter( 'wp_insert_post_data', 'mankai_portal_replace_em_dashes_in_post_data', 9 );


//
// ====== LEDGER CALCULATIONS (request-cached) ======
//


/**
 * Get totals for a project in a single SQL query, cached per request.
 */
