# ownwAIre website

Everything in `website/` is published at https://ownwaire.com. The pages there are built, so edit the sources and then run:

    python3 build.py

- `pages/home.html`, `pages/about.html`: page designs, shared by all 8 languages
- `pages/content/<language>.txt`: the words, one line per text
- `blog/`: Chai Break
- `website/careers/`, `website/admin/`, `website/inc/`: jobs and job applications (PHP), edited directly. Jobs are added and edited in the portal, not here. Applications and CVs are stored on the server in `careers-data/`, next to the web folder, and never in this repo
- `website/privacy.html`, `nav.css`, `nav.js`, `llms.txt`: edited directly
