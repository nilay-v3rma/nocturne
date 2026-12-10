# Case study: Nocturne

A fictional short-film festival site that a team without developers can run. It is a portfolio project, not a client site.

![The Nocturne home page](images/home.jpg)

## Problem

Festivals and institutions publish events, take registrations and follow up through a CRM. Three things often go wrong: every change needs a developer, sign-ups are lost when the CRM is down, and the site handling personal data is poorly protected.

## Approach

- **Let editors edit.** Add a screening once, and it appears in the schedule, on each film's page and in the booking form. The editor explains missing details in plain words.
- **Save first, send second.** Each registration is stored with a delivery job, so a CRM outage never reaches visitors or loses a lead.
- **Keep it small.** One custom plugin, one block theme and one third-party plugin. No page builder and no build step.

## Stack

WordPress 7.2 block theme, PHP 8.4, MariaDB and Docker. Tested with PHPUnit, Playwright, axe, Lighthouse and OWASP ZAP. The CRM is a mock that verifies signatures.

## Three hard problems

**1. Selling the last seat once.** Two people booking together could both pass a "seats left?" check. A database lock for each screening makes the check and the save one step. Tests fill a room and confirm it cannot be overbooked.

**2. Delivering to a CRM that fails.** A lead and its delivery job are saved in one transaction. Failed sends are retried over about 15 hours with the same idempotency key, so the CRM can ignore repeats. A test makes the CRM fail, then confirms the lead arrives once.

**3. A security header that looked right but wasn't.** Tests showed no policy errors in the admin. A ZAP scan showed why: WordPress was replacing the policy with its own weaker one. The fix revealed that the real policy would have broken the media library. Tests now check which policy is in force, as well as that nothing breaks.

## Results

Measured on the local development site on 10 December 2026. A live server will be slower.

| Measure | Result |
|---|---|
| Lighthouse on mobile: home, programme and a film page | 100 in all four categories, in each of three runs |
| Accessibility checks (axe) | No violations on 17 pages |
| Automated tests | @TOTAL@ passing: @UNITN@ unit, @INTN@ integration, @E2EN@ browser |
| ZAP baseline scan | 0 failures, 9 reviewed warnings |

## Next steps

1. Deploy to a public host and repeat the measurements.
2. Test with people who use screen readers, and with a real festival editor.
3. Connect a real CRM. Meritto would need its current API documentation.
