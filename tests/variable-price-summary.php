<?php
/** Standalone regression checks: php tests/variable-price-summary.php */
define( 'ABSPATH', __DIR__ );
spl_autoload_register( static function( $class ) {
    $prefixes = [
        'Crafium\\AppNatively\\App\\' => dirname( __DIR__ ) . '/app/',
        'Crafium\\AppNatively\\WpMVC\\DTO\\' => dirname( __DIR__ ) . '/vendor/vendor-src/wpmvc/framework/src/DTO/',
    ];
    foreach ( $prefixes as $prefix => $root ) {
        if ( strpos( $class, $prefix ) === 0 ) {
            $file = $root . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
            if ( is_file( $file ) ) require_once $file;
        }
    }
} );

use Crafium\AppNatively\App\Integrations\Ecommerce\WooCommerce\VariablePriceSummary;
use Crafium\AppNatively\App\Integrations\Ecommerce\WooCommerce\ProductRepository;
use Crafium\AppNatively\App\Http\Controllers\Ecommerce\ProductController;
use Crafium\AppNatively\App\Http\Controllers\Ecommerce\WishlistController;

// Only the WooCommerce boundary is stubbed; summary, repository mapping and DTO serialization are real.
class WC_Product_Variable {
    public array $prices;
    public bool $sale;
    public bool $variable = true;
    public int $child_reads = 0;
    public function __construct( array $active, array $regular, bool $sale ) {
        $this->prices = [ 'price' => $active, 'regular_price' => $regular ];
        $this->sale = $sale;
    }
    public function get_variation_prices( $for_display = false ) {
        check( $for_display, false, 'raw-price tax basis' );
        return $this->prices;
    }
    public function is_on_sale() { return $this->sale; }
    public function is_type( $type ) { return $this->variable && $type === 'variable'; }
    public function get_price() { return '80'; }
    public function get_regular_price() { return ''; }
    public function get_length() { return ''; }
    public function get_width() { return ''; }
    public function get_height() { return ''; }
    public function get_children() { $this->child_reads++; return []; }
}
function wc_get_product( $id ) { return $GLOBALS['fixture_product']; }
function get_woocommerce_currency() { return 'USD'; }
function get_option( $name ) { return 'cm'; }
function check( $actual, $expected, $label ) {
    if ( $actual !== $expected ) throw new RuntimeException( $label . ': ' . json_encode( [ 'actual' => $actual, 'expected' => $expected ] ) );
}
function summary( $min, $max, $compare = null ) {
    return [ 'min_price' => $min, 'max_price' => $max, 'compare_at_price' => $compare ];
}
$cases = [
    [ 'range', [ '120', '80' ], [ '150', '100' ], true, summary( '80', '120' ) ],
    [ 'uniform sale', [ '80', '80' ], [ '100', '100' ], true, summary( '80', '80', '100' ) ],
    [ 'uniform regular', [ '100', '100' ], [ '100', '100' ], false, summary( '100', '100' ) ],
    [ 'different regular prices', [ '80', '80' ], [ '100', '120' ], true, summary( '80', '80' ) ],
    [ 'inactive sale', [ '100', '100' ], [ '100', '100' ], false, summary( '100', '100' ) ],
    [ 'sale flag required', [ '80', '80' ], [ '100', '100' ], false, summary( '80', '80' ) ],
    [ 'zero sale', [ '0', '0' ], [ '100', '100' ], true, summary( '0', '0', '100' ) ],
    [ 'zero minimum', [ '0', '80' ], [ '100', '100' ], true, summary( '0', '80' ) ],
    [ 'missing active price', [ '', '80' ], [ '100', '100' ], true, summary( '80', '80', '100' ) ],
    [ 'missing regular price', [ '80', '80' ], [ '', '100' ], true, summary( '80', '80' ) ],
    [ 'empty variations', [], [], false, summary( null, null ) ],
    [ 'unpriced variations', [ '', '' ], [ '', '' ], false, summary( null, null ) ],
    [ 'numeric equality', [ '80', '80.00' ], [ '100', '100.00' ], true, summary( '80', '80.00', '100' ) ],
];
$repository_class = new ReflectionClass( ProductRepository::class );
$repository = $repository_class->newInstanceWithoutConstructor();
$map = $repository_class->getMethod( 'map_product_to_dto' );
$map->setAccessible( true );
foreach ( $cases as [ $label, $active, $regular, $sale, $expected ] ) {
    $GLOBALS['fixture_product'] = new WC_Product_Variable( $active, $regular, $sale );
    check( VariablePriceSummary::from_product( $GLOBALS['fixture_product'] ), $expected, $label );
    $dto = $map->invoke( $repository, 1, [ 'price', 'compare_at_price', 'on_sale', 'price_summary' ] );
    $serialized = json_decode( json_encode( $dto ), true );
    check( $serialized['price_summary'], $expected, $label . ' serialized' );
    check( $serialized['price'], '80', 'legacy price preserved' );
    check( $serialized['compare_at_price'], '', 'legacy comparison preserved' );
    check( $serialized['variants'], [], 'no list variation payload' );
    check( $GLOBALS['fixture_product']->child_reads, 0, 'no full child mapping on lists' );
}
$GLOBALS['fixture_product']->variable = false;
check( $map->invoke( $repository, 1, [ 'price_summary' ] )->get_price_summary(), null, 'simple product unchanged' );
foreach ( [ ProductController::class, WishlistController::class ] as $controller_class ) {
    $fields = ( new ReflectionClass( $controller_class ) )->getDefaultProperties();
    check( in_array( 'price_summary', $fields['allowed_fields'], true ), true, $controller_class . ' list fields' );
    check( in_array( 'variants', $fields['allowed_fields'], true ), false, 'variants stay detail-only' );
    if ( isset( $fields['detail_only_fields'] ) ) {
        check( in_array( 'price_summary', array_merge( $fields['allowed_fields'], $fields['detail_only_fields'] ), true ), true, 'detail fields' );
    }
}
echo count( $cases ) . " pricing scenarios plus serialization and field checks passed.\n";
