# ownwAIre website

Everything in `website/` is published at https://ownwaire.com. The pages there are built, so edit the sources and then run:

    python3 build.py

To publish, push `main`, then update the `hostinger` branch, which holds only the files in `website/` and is what Hostinger serves:

    git subtree split --prefix=website -b hostinger && git push origin hostinger

- `pages/home.html`, `pages/about.html`: page designs, shared by all 8 languages
- `pages/content/<language>.txt`: the words, one line per text
- `blog/`: Chai Break. Full English articles in `blog/articles/`, short answers in the other languages in `blog/content/`. After a new article or title, run `node blog/cards.cjs` first to draw its share picture. The build also writes `feed.xml`, `index.json`, a Markdown copy of each article, the sitemap and the article list in `llms.txt`
- `website/careers/`, `website/admin/`, `website/inc/`: jobs, job applications, the owners list and team sign-ins (PHP), edited directly. Jobs, owners and people are added in the portal, not here. Hostinger runs `website/inc/remind.php` every hour; it emails the day's follow-ups once, from 8 am. Applications and CVs are stored on the server in `careers-data/`, next to the web folder, and never in this repo
- `website/privacy.html`, `nav.css`, `nav.js`, `llms.txt` (all but its article list): edited directly
