<?php

namespace Crafium\AppNatively\App\Integrations\Ecommerce\WooCommerce;

defined( 'ABSPATH' ) || exit;

/** Product-level pricing without sending every variation on product lists. */
class VariablePriceSummary {
    public static function from_product( \WC_Product_Variable $product, ?bool $on_sale = null ): array {
        // Keep the API's raw-price tax basis. WooCommerce handles eligible children,
        // active sales, pricing filters and caching before returning these arrays.
        $prices       = $product->get_variation_prices( false );
        $valid_amount = static fn( $value ) => is_numeric( $value ) && is_finite( (float) $value ) && (float) $value >= 0;
        $active       = array_filter( $prices['price'] ?? [], $valid_amount );
        $summary      = [
            'min_price'        => null,
            'max_price'        => null,
            'compare_at_price' => null
        ];

        if ( ! $active ) {
            return $summary;
        }

        // WooCommerce sorts each price array; filtering preserves that order.
        $summary['min_price'] = (string) reset( $active );
        $summary['max_price'] = (string) end( $active );

        if ( (float) $summary['min_price'] !== (float) $summary['max_price'] ) {
            return $summary;
        }

        $regular = array_filter( array_intersect_key( $prices['regular_price'] ?? [], $active ), $valid_amount );
        if ( count( $regular ) !== count( $active ) ) {
            return $summary;
        }

        $min_regular = (string) reset( $regular );
        $max_regular = (string) end( $regular );
        if ( (float) $min_regular === (float) $max_regular && (float) $min_regular > (float) $summary['min_price'] && ( $on_sale ?? $product->is_on_sale() ) ) {
            $summary['compare_at_price'] = $min_regular;
        }

        return $summary;
    }
}
