"""Check the actual submission ZIP, not the GitHub edition."""
import re
import sys
from zipfile import ZipFile

root = 'advanced-divi-forms/'
with ZipFile(sys.argv[1]) as z:
    names = z.namelist()
    assert not z.testzip() and len(names) == len(set(names))
    assert all(n.startswith(root) and '..' not in n.split('/') for n in names)
    header = z.read(root + 'advanced-divi-forms.php').decode()
    readme = z.read(root + 'readme.txt').decode()
    assert 'Update URI:' not in header, 'External update channel in directory package'
    assert 'Forms → Updates' not in readme and 'GitHub' not in readme
    assert '== Screenshots ==' in readme
    match = re.search(r'\* Version: ([0-9.]+)', header)
    assert match
    version = match[1]
    assert f'Stable tag: {version}\n' in readme
    assert root + 'LICENSE' in names and root + 'languages/advanced-divi-forms-de_DE.mo' in names
    for name in names:
        assert not name.endswith(('github-updater.php', 'update-admin.php', 'signed-updates.php', 'release-key.php'))
        if name.endswith('.php'):
            data = z.read(name)
            assert not any(x in data for x in (b'api.github.com', b'upgrader_pre_download', b'update_plugins_github', b'adf_get_github_update')), name
print('WordPress.org ZIP checks passed:', version)
