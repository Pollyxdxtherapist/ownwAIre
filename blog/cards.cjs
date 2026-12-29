// Draws the picture shown when an article is shared: blog/img/<article>.png. Run after adding an article or changing a title: node blog/cards.cjs
const fs = require('fs'), path = require('path'), {chromium} = require('playwright');
const dir = path.join(__dirname, 'articles'), out = path.join(__dirname, 'img');
const cup = fs.readFileSync(path.join(__dirname, 'build.py'), 'utf8').match(/<svg class="cup"[\s\S]*?<\/svg>/)[0];
const topics = {money: 'Money', rules: 'Tax and rules', people: 'People', software: 'Software and AI', growth: 'Growth'};
(async () => {
  fs.mkdirSync(out, {recursive: true});
  const b = await chromium.launch(), p = await b.newPage({viewport: {width: 1200, height: 630}});
  const pages = fs.readdirSync(dir).filter(f => f.endsWith('.md')).map(f => {
    const t = fs.readFileSync(path.join(dir, f), 'utf8'), get = k => t.match(new RegExp(`^${k}: (.*)$`, 'm'))[1];
    return [f.slice(0, -3), get('title'), topics[get('topic')]];
  });
  pages.push(['start', 'Clear guides for business owners', 'Chai Break']);
  for (const [name, title, topic] of pages) {
    await p.setContent(`<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anek+Latin:wght@600;800&display=swap"><style>*{box-sizing:border-box;margin:0}body{width:1200px;height:630px;background:#000;color:#fff;font-family:"Anek Latin",sans-serif;padding:64px 70px;display:grid;grid-template-columns:1fr 250px;grid-template-rows:auto 1fr auto;gap:0 50px}
      p{font-size:32px;font-weight:600;color:#90ebb2}h1{align-self:center;font-weight:800;font-size:${title.length > 48 ? 70 : 80}px;line-height:1.06;letter-spacing:-.015em;text-wrap:balance}svg{align-self:center;width:250px}.b{font-size:34px;font-weight:800;grid-column:1/3}.b b{color:#90ebb2}.b span{color:#c4c4b9;font-weight:600}</style>
      <p style="grid-column:1/3">${topic}</p><h1>${title}</h1>${cup}<div class="b">ownw<b>AI</b>re <span>&nbsp;Chai Break</span></div>`, {waitUntil: 'networkidle'});
    await p.evaluate(() => document.fonts.ready);
    await p.screenshot({path: path.join(out, name + '.png')});
  }
  await b.close();
  console.log(pages.length, 'pictures');
})();
