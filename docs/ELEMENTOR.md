# Elementor

The site does not use Elementor. This note is for a team that wants to add it. It covers Elementor Free only.

**Tested on 10 December 2026:** with Elementor 4.4.3 active, five public pages loaded normally, and the content policy blocked one Elementor script on each. Elementor's setup screen opened, but its requests for Google Fonts were blocked. Building a page with it, and the opt-in below, have not been tested.

## What to know first

- **Templates stay in the theme.** Elementor Free edits page content. Replacing headers, footers, archives or single-post layouts needs Elementor Pro.
- **It conflicts with the content policy.** Elementor prints inline scripts, which the site blocks. Pages built with it need the opt-in below, which weakens protection against injected scripts on every public page.

## Where each template is edited

| Page | WordPress template | Elementor Free |
|---|---|---|
| Home, About and other pages | `front-page.html`, `page.html`, `page-wide.html` | Can edit the content area |
| Programme, Schedule, Jury, Dispatches | `archive-nct_*.html` | No |
| A film, screening, person or dispatch | `single-nct_*.html` | No. These use the site's own fields |
| Header and footer | `parts/` | No |

Inside Elementor, the Shortcode widget can place the forms with `[nocturne_register_form]` and `[nocturne_signup_form]`.

## Turn it on

Add this to a small plugin of your own. It relaxes the policy for public scripts.

```php
add_filter( 'nocturne_csp', function ( $policy, $backend ) {
	if ( ! $backend ) {
		$policy['script-src'] = array( "'self'", "'unsafe-inline'" );
	}
	return $policy;
}, 10, 2 );
```

Set `NOCTURNE_CSP_MODE` to `report-only` first, and look for problems in the browser console. Elementor may also load Google Fonts, which the policy blocks. Turn them off in Elementor's settings, which also avoids sending visitors' addresses to Google.
