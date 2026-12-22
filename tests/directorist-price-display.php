<?php
/** Standalone regression checks: php tests/directorist-price-display.php */
define( 'ABSPATH', __DIR__ );
spl_autoload_register( static function( $class ) {
    $prefixes = [
        'Crafium\\AppNatively\\App\\' => dirname( __DIR__ ) . '/app/',
        'Crafium\\AppNatively\\WpMVC\\' => dirname( __DIR__ ) . '/vendor/vendor-src/wpmvc/framework/src/',
    ];
    foreach ( $prefixes as $prefix => $root ) {
        if ( strpos( $class, $prefix ) === 0 ) {
            $file = $root . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
            if ( is_file( $file ) ) require_once $file;
        }
    }
} );

// Use the real Directorist pricing helpers, integration mapper and DTO serialization.
// Only WordPress storage, settings, translations and currency functions are stubbed.
$directorist_root = dirname( __DIR__, 2 ) . '/directorist/includes/';
foreach ( [ 'uri', 'markup', 'icon' ] as $trait ) {
    require_once $directorist_root . 'helpers/trait-' . $trait . '-helper.php';
}
require_once $directorist_root . 'class-helper.php';

class WP_Post { public int $ID = 1; }
function get_post_meta( $id, $key, $single ) { return $GLOBALS['meta'][$key] ?? ''; }
function directorist_clean( $value ) { return strip_tags( (string) $value ); }
function wp_strip_all_tags( $value ) { return strip_tags( $value ); }
function directorist_get_listing_directory( $id ) { return 1; }
function get_term_meta( $id, $key, $single ) {
    return [ 'fields' => [ 'pricing' => [ 'pricing_type' => $GLOBALS['default_mode'] ] ] ];
}
function apply_filters( $hook, $value, ...$args ) { return $value; }
function __( $text, $domain ) {
    if ( $domain !== 'directorist' ) throw new RuntimeException( 'Wrong translation domain' );
    return $GLOBALS['translations'][$text] ?? $text;
}
function directorist_get_currency() { return $GLOBALS['currency']; }
function atbdp_currency_symbol( $currency ) {
    return [ 'USD' => '&#36;', 'BDT' => '&#2547;', 'EUR' => '&euro;' ][$currency];
}
function directorist_get_currency_position() { return $GLOBALS['position']; }
function get_directorist_option( $key, $default ) { return $default; }
function atbdp_format_amount( $price, $decimals ) { return number_format( (float) $price, $decimals ? 2 : 0 ); }
function check( $actual, $expected, $label ) {
    if ( $actual !== $expected ) throw new RuntimeException( $label . ': ' . json_encode( [ $actual, $expected ] ) );
}

$class = new ReflectionClass( Crafium\AppNatively\App\Integrations\Directory\Directorist::class );
$integration = $class->newInstanceWithoutConstructor();
$map = $class->getMethod( 'map_listing_to_dto' );
$map->setAccessible( true );
$cases = [
    [ 'ultra high', 'range', 'skimming', '99', 'Ultra High ($$$$)' ],
    [ 'moderate', 'range', 'moderate', '', 'Moderate ($$$)' ],
    [ 'economy', 'range', 'economy', '', 'Economy ($$)' ],
    [ 'cheap', 'range', 'bellow_economy', '', 'Cheap ($)' ],
    [ 'BDT', 'range', 'skimming', '', 'Ultra High (৳৳৳৳)', 'BDT' ],
    [ 'translated', 'range', 'skimming', '', 'Très cher (€€€€)', 'EUR', [ 'Ultra High (%s)' => 'Très cher (%s)' ] ],
    [ 'plain text', 'range', 'skimming', '', 'Ultra High ($$$$)', 'USD', [ 'Ultra High (%s)' => '<b>Ultra High</b> (%s)' ] ],
    [ 'fixed ignores stale range', 'price', 'skimming', '120', '$120.00' ],
    [ 'zero', 'price', 'skimming', '0', '$0.00' ],
    [ 'missing fixed price', 'price', 'skimming', '', '' ],
    [ 'unknown range', 'range', 'unknown', '120', '' ],
    [ 'missing range', 'range', '', '120', '' ],
    [ 'directory range default', '', 'economy', '120', 'Economy ($$)', 'USD', [], 'price_range' ],
    [ 'directory fixed default', '', 'economy', '120', '$120.00' ],
    [ 'currency after amount', 'price', '', '120', '120.00€', 'EUR', [], 'price', 'after' ],
];
foreach ( $cases as $case ) {
    [ $label, $mode, $range, $price, $expected ] = $case;
    $GLOBALS['meta'] = [ '_price' => $price, '_atbd_listing_pricing' => $mode, '_price_range' => $range ];
    $GLOBALS['currency'] = $case[5] ?? 'USD';
    $GLOBALS['translations'] = $case[6] ?? [];
    $GLOBALS['default_mode'] = $case[7] ?? 'price';
    $GLOBALS['position'] = $case[8] ?? 'before';
    $dto = $map->invoke( $integration, new WP_Post(), [ 'id', 'pricing' ] );
    $data = json_decode( json_encode( $dto ), true );
    check( $data['pricing'], [ 'price' => $price, 'price_type' => $mode, 'price_range' => $range, 'display' => $expected ], $label );
}
foreach ( [
    Crafium\AppNatively\App\Http\Controllers\Directory\ListingController::class,
    Crafium\AppNatively\App\Http\Controllers\Directory\WishlistController::class,
] as $controller ) {
    $fields = ( new ReflectionClass( $controller ) )->getDefaultProperties()['allowed_fields'];
    check( in_array( 'pricing', $fields, true ), true, $controller . ' exposes pricing' );
}
echo count( $cases ) . " Directorist pricing scenarios plus serialization and field checks passed.\n";
