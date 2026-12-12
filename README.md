# Geoto Postcode Check for WooCommerce

Dutch address autocomplete for the WooCommerce checkout, powered by the [Geoto](https://geoto.nl) API: customers enter postcode and house number, the plugin fills in street and city from the official BAG register and checks the address again when the order is placed.

- Cart & Checkout blocks and the classic shortcode checkout, plus My Account address forms
- Only active for the Netherlands; other countries are untouched
- API key stays on the server; every Geoto request is rate-limited per visitor and per shop
- Fails open: orders are only refused for addresses Geoto confirms do not exist, never because Geoto is unavailable
- HPOS compatible, PHP 7.4+, WordPress 6.6+, WooCommerce 9.9+

The plugin is distributed through [WordPress.org](https://wordpress.org/plugins/geoto-postcode-check/); `readme.txt` is the user-facing documentation.

## Development

```bash
# Link into a local WordPress install
ln -s "$PWD" /path/to/wordpress/wp-content/plugins/geoto-postcode-check

# Point the plugin at a local or sandbox Geoto API (e.g. in a mu-plugin)
add_filter( 'geoto_pc_api_base_url', fn () => 'http://localhost:8000/api/v1' );
```

Translations are delivered by [translate.wordpress.org](https://translate.wordpress.org/); `languages/` (excluded from the release) holds the template and the Dutch translation to import there. Regenerate the template with `wp i18n make-pot . languages/geoto-postcode-check.pot --exclude=assets`.

### Hooks

| Hook | Type | Purpose |
|------|------|---------|
| `geoto_pc_api_base_url` | filter | API base URL (default `https://geoto.nl/api/v1`) |
| `geoto_pc_cache_ttl` | filter | Seconds a found address is cached (default one day) |
| `geoto_pc_rate_limit` | filter | Geoto lookups per visitor per 10 minutes (default 60) |
| `geoto_pc_site_rate_limit` | filter | Geoto lookups per shop per hour (default 1000) |
| `geoto_pc_client_ip` | filter | Visitor IP used for rate limiting (for shops behind a proxy/CDN) |

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
