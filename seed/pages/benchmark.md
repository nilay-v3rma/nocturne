Before designing Nocturne, we looked at two film festivals and two institutions with a similar mix of content: things to attend or study, events, people, news, and a form that captures interest.

## What we measured

Each homepage was loaded on 10 December 2026. Lighthouse 13.8.0 simulated a mid-range phone. The axe-core tool checked for WCAG 2.2 A and AA problems on a desktop-sized screen.

| Site | Performance | Accessibility | Best practices | SEO | Page weight | axe rules failed |
|---|---|---|---|---|---|---|
| [IDFA](https://www.idfa.nl/en/) | 47 | 96 | 96 | 91 | 2.9 MB | 1 |
| [Clermont-Ferrand Short Film Festival](https://www.lecourt-clermont.org/) | 62 | 88 | 100 | 100 | 1.1 MB | 4 |
| [National Film and Television School](https://nfts.co.uk/) | 37 | 99 | 92 | 92 | 12.2 MB | 0 |
| [London Business School](https://www.london.edu/) | 66 | 90 | 81 | 85 | 1.8 MB | 3 |

These are single test runs of one page each. Scores vary between runs, and they do not show whether a whole site is accessible.

## IDFA

A documentary festival in Amsterdam. The homepage leads with a current programme, followed by the schedule, news and a guide to finding your way around.

**What we took:** lead with what is on now, and put the schedule one click away.

## Clermont-Ferrand Short Film Festival

The closest match in subject. Its menu separates the public festival, the professional market and practical information, and the page includes detailed structured data. The homepage has no main heading or main landmark, which makes it harder to navigate with a screen reader.

**What we took:** structured data for search engines. **What we did differently:** one main heading and clear landmarks on every page.

## National Film and Television School

News leads the homepage, and the axe check found no problems. It is also the heaviest page we tested: it made 110 requests to 24 different servers.

**What we took:** news as a first-class content type. **What we did differently:** everything is served from our own domain.

## London Business School

A large site with a deep menu, a skip link, and a "How to apply" link under almost every programme.

**What we took:** repeat the main action wherever people make a decision. Here, every screening has its own Reserve button. **What we did differently:** five menu items instead of dozens, which suits a smaller site.

## What this meant for Nocturne

- **Structure:** four content types, each with its own listing that updates itself.
- **Navigation:** five links and one highlighted action.
- **Performance:** self-hosted fonts, no third-party scripts, and videos that load only when played.
- **Accessibility:** automated checks on every type of page, at five screen widths.
