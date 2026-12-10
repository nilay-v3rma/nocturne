# Video script (4 minutes)

## Before recording

1. Run `make up`, then set up two-factor login for your account.
2. Create a Festival Editor account for the demo, and set up its two-factor login too.
3. Run `docker compose run --rm cli eval-file /seed/demo-registrations.php` for sample registrations.
4. Open these tabs: the home page, the editor's dashboard, and the mock CRM at <http://127.0.0.1:8090>.
5. Set the browser to 1920 × 1080 at 110% zoom, and turn notifications off.

## Shots

| Time | On screen | Say |
|---|---|---|
| 0:00 | Home page, scrolling slowly | "This is Nocturne, a fictional short-film festival. It's a WordPress site I built to show how a team without developers can run its own site, with sign-ups going straight to a CRM." |
| 0:25 | Programme. Filter by genre, then open a film | "It's a block theme with no page builder. The filters work without JavaScript, and every page is tested against accessibility rules." |
| 0:45 | Sign in, including the two-factor code | "I'm signing in as a festival editor, not an administrator. Two-factor login is compulsory. Notice there's no Plugins or Settings menu. Editors see only what they need." |
| 1:05 | **Screenings > Add a screening**. Type "Midnight Encore" and choose Publish | "Let's add a screening. I'll try publishing too early. It tells me what's missing, in plain words." |
| 1:25 | Fill in date, venue, two films and 40 seats. Publish | "A date, a venue, two films, forty seats. No code." |
| 1:50 | Schedule, then a film page, then the Reserve form's menu | "I added it once. It's in the schedule, on each film's page, and in the reservation form." |
| 2:15 | Reserve two seats as "Asha Verlind", `asha@example.com` | "Now I'm a visitor reserving two seats. Consent is required, and the page sets no cookies." |
| 2:40 | **Registrations** | "The reservation is here, waiting to go to the CRM." |
| 2:50 | Mock CRM tab, until the lead appears (up to a minute; cut the wait) | "And here it is in a stand-in CRM. Each delivery is signed, so the CRM can tell it's genuine." |
| 3:10 | Choose **Start failing**. Make another reservation; show it confirmed, then Waiting | "What if the CRM goes down? Visitors notice nothing. The site saves the registration and keeps trying for about fifteen hours." |
| 3:30 | Choose **Start working**. Show Delivered (cut the wait) | "When it comes back, the lead arrives once. No duplicates." |
| 3:40 | **Security Health** as an administrator | "Administrators get a security checklist and an audit log." |
| 3:50 | Home page | "The code, tests and documentation are in the repository. Thanks for watching." |
