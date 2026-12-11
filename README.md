# Geoto Postcode Check for WooCommerce

Dutch address autocomplete for the WooCommerce checkout, powered by the [Geoto](https://geoto.nl) API: customers enter postcode and house number, the plugin fills in street and city from the official BAG register and checks the address again when the order is placed.

- Cart & Checkout blocks and the classic shortcode checkout, plus My Account address forms
- Only active for the Netherlands; other countries are untouched
- API key stays on the server (front end calls a rate-limited REST proxy on the shop)
- Fails open: if Geoto is unavailable, orders are never blocked
- HPOS compatible, PHP 7.4+, WordPress 6.6+, WooCommerce 9.9+

The plugin is distributed through [WordPress.org](https://wordpress.org/plugins/geoto-postcode-check-for-woocommerce/); `readme.txt` is the user-facing documentation.

## Development

```bash
# Link into a local WordPress install
ln -s "$PWD" /path/to/wordpress/wp-content/plugins/geoto-postcode-check-for-woocommerce

# Point the plugin at a local or sandbox Geoto API (e.g. in a mu-plugin)
add_filter( 'geoto_pc_api_base_url', fn () => 'http://localhost:8000/api/v1' );
```

Translations: `wp i18n make-pot . languages/geoto-postcode-check-for-woocommerce.pot`, then update `languages/geoto-postcode-check-for-woocommerce-nl_NL.po` and run `wp i18n make-mo languages`.

### Hooks

| Hook | Type | Purpose |
|------|------|---------|
| `geoto_pc_api_base_url` | filter | API base URL (default `https://geoto.nl/api/v1`) |
| `geoto_pc_cache_ttl` | filter | Seconds a found address is cached (default one day) |
| `geoto_pc_rate_limit` | filter | Lookups per visitor per 10 minutes (default 60) |

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
