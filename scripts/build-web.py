# কম্পিউটারের ওয়েব অ্যাপ বানায়: dist/web ফোল্ডার ও zip
import shutil, pathlib
from PIL import Image

root = pathlib.Path(__file__).resolve().parent.parent
out = root / 'dist' / 'web' / 'app'
shutil.rmtree(root / 'dist', ignore_errors=True)
shutil.copytree(root / 'www', out)
for f in ('manifest.webmanifest', 'sw.js'):
    shutil.copy(root / 'web' / f, out / f)
logo = Image.open(out / 'logo.png').convert('RGBA')
for n in (192, 512):
    logo.resize((n, n), Image.LANCZOS).save(out / f'icon-{n}.png')
page = (out / 'index.html').read_text()
head = '<link rel="manifest" href="manifest.webmanifest"><link rel="icon" href="icon-192.png"><meta name="theme-color" content="#8a1030">\n</head>'
page = page.replace('</head>', head, 1).replace('</body>', "<script>if('serviceWorker' in navigator)navigator.serviceWorker.register('sw.js')</script>\n</body>", 1)
(out / 'index.html').write_text(page)
shutil.make_archive(str(root / 'dist' / 'hisab-khata-web'), 'zip', root / 'dist' / 'web')
