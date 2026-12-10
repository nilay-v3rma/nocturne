# Admin Handbook

This handbook is for the people who run the festival website. You do not need to know any code. Each section is one task.

## Sign in

1. Go to your website address followed by `/wp-admin`.
2. Enter your username and password.
3. Enter the six-digit code from the authenticator app on your phone.

The first time, you will be taken to your profile to set up the app. Scroll to "Two-Factor Options", turn on "Authenticator App", scan the square code with the app, type the six digits it shows, and save. Then create recovery codes and keep them somewhere safe. They let you in if you lose your phone.

Five wrong passwords lock you out for 15 minutes. If you lose your phone and your recovery codes, ask an administrator.

![Adding a screening in the editor](images/add-screening.jpg)

## Add a film

1. In the left menu, choose **Films**, then **Add a film**.
2. Type the film's title and, below it, the synopsis.
3. On the right, under **Details**, fill in the director. The other details are optional.
4. Choose a genre, a competition section and a country.
5. Choose **Choose a poster** and pick an image. In the image's "Alternative text" box, describe the image for people who cannot see it.
6. Choose **Publish**.

The film now appears in the Programme. Tall posters, two parts wide by three parts high, look best.

## Add a screening

1. Choose **Screenings**, then **Add a screening**.
2. Type a name, such as "Opening Night".
3. On the right, under **Details**, fill in the date and time, the venue, the films and the number of seats.
4. Choose **Publish**.

You do not have to change any other page. The screening appears in the Schedule, on the page of each film in it, and in the reservation form. It also appears on the home page if it is one of the next screenings.

"Few left" and "Sold out" appear by themselves as seats are taken. To stop reservations early, turn off **Registration is open**.

If you see "Not published yet", the message tells you which detail is missing.

## Add a jury member or guest

1. Choose **Jury & Guests**, then **Add a person**.
2. Type their name and, below it, a short biography.
3. Under **Details**, choose their role.
4. Choose **Choose a photo**, then **Publish**.

## Publish a dispatch

Dispatches are the festival's news.

1. Choose **Dispatches**, then **Add a dispatch**.
2. Type a headline and the story.
3. Choose a topic and add an image.
4. To keep it at the top of the list, turn on **Pin to the top**.
5. Choose **Publish**.

To publish later, choose the publish date on the right before you publish.

## Edit the home page

1. Choose **Pages**, then **Home**.
2. Click any text or button and type.
3. To add a section, choose the **+** at the top left, then **Patterns**, then **Nocturne**.
4. To move or remove a section, click it and use the small toolbar above it.
5. Choose **Save**.

The films, screenings and dispatches on the home page update themselves. If you make a mistake, use **Undo**, or open **Revisions** on the right to go back to an earlier version.

## Change colours and fonts

Only administrators can do this.

1. Choose **Appearance**, then **Editor**, then **Styles**.
2. To try the light version of the design, choose **Matinee**.
3. Choose **Colors** or **Typography** to change one thing at a time.
4. Choose **Save**. The change applies to every page.

Check that text is still easy to read. The editor warns you when colours are too similar.

## Edit a template

A template is the layout shared by many pages, such as every film page. Only administrators can change one.

1. Choose **Appearance**, then **Editor**, then **Templates**.
2. Choose a template and make your change.
3. Choose **Save**.

To undo everything, open the template's menu and choose **Reset**.

## See who has registered

1. Choose **Registrations**.
2. Use the menus above the list to show one screening, one type or one CRM status. You can also search for an email address.

This list holds personal information. Do not share screenshots of it.

![The registrations list](images/registrations.jpg)

## Download registrations

1. Choose **Registrations**.
2. Filter the list to what you need.
3. Choose **Export to CSV** and open the file in Excel or Google Sheets.

Each download is recorded. Delete the file when you have finished. Some phone numbers begin with an apostrophe ('). It stops the spreadsheet from treating them as formulas.

## If registrations do not reach the CRM

Nothing is lost. Every registration is saved on this website first, and the site tries the CRM again for about 15 hours.

Look at the **CRM** column in **Registrations**:

| Status | Meaning | What to do |
|---|---|---|
| Waiting | It will be sent within a minute, or is waiting to try again | Nothing |
| Delivered | The CRM has it | Nothing |
| Failed | The site has stopped trying | Follow the steps below |

1. Ask whoever runs the CRM whether it is working.
2. Ask an administrator to open **Settings**, then **Nocturne CRM**, and choose **Send a test message**.
3. When the test works, point at each failed registration and choose **Send again**.

## When someone asks about their data

An administrator can do this.

- **To see their data:** choose **Tools**, then **Export Personal Data**, and enter their email address.
- **To delete it:** choose **Tools**, then **Erase Personal Data**.

Erasing here does not erase data already sent to the CRM. Ask whoever runs the CRM to delete it there too.

## Update the site safely

On a live site, updates are locked on purpose and a developer installs them. Security updates should not wait more than a few days.

If your administrator has unlocked updates:

1. Make a backup with your hosting company's tool.
2. Choose **Dashboard**, then **Updates**.
3. Update plugins first, then WordPress.
4. Open the home page, a film page and the reservation form, and check that they work.
5. If something is broken, restore the backup.

## Check that the site is healthy

Administrators can choose **Tools**, then **Security Health**. Anything marked **Fix now** should go to a developer the same day. Items marked **Check** can wait for a routine visit.
