#!/usr/bin/env python3
"""Refuse runtime panel changes outside the fingerprinted backend delta."""
import json
from pathlib import Path
import subprocess
import sys

root,base,revision=sys.argv[1:]
def git(*args):return subprocess.check_output(['git','-C',root,*args])
config=json.loads(git('show',revision+':deploy/xboard-test/node-actions-overlay.lock.json'))
assert config['base_panel_commit']==base
adapter='panel/adapters/xboard/e68fec50ef48d86f7666c5ff5e758f2a6e9fa313/servers.py'
routes=adapter.replace('servers.py','routes.py')
allowed={'panel/files/'+rel for rel,entry in config['files'].items() if entry['kind']=='copy'}
allowed.update({adapter,routes})
installer='panel/apply.py'
before=git('show',base+':'+installer)
line=b"        path=str(file.relative_to(BASE/'files'))\n"
assert before.count(line)==1
assert git('show',revision+':'+installer)==before.replace(line,b"        path=file.relative_to(BASE/'files').as_posix()\n",1)
allowed.add(installer)
subscription=adapter.replace('servers.py','subscription.py')
allowed.add(subscription)
old=git('show',base+':'+subscription)
label="                    $item['name'] = \\\\App\\\\SnellExtension\\\\NativeSubscriptionLabels::name($item, $item['name']) ?? $item['name'];\n".encode()
for method in (b'$line = ', b'$entry = '):
    anchor=b'                    '+method+br'\\App\\SnellExtension\\Format::'
    assert old.count(anchor)==1
    old=old.replace(anchor,label+anchor,1)
assert git('show',revision+':'+subscription)==old,'unexpected subscription adapter change'
changed=set(git('diff','--name-only',base,revision,'--','panel','deploy/xboard-test/Dockerfile').decode().splitlines())
assert all(path in allowed or path.startswith('panel/tests/') for path in changed),'unreviewed runtime panel change'
old=git('show',base+':'+adapter)
anchor=b"            'mode' => ['type' => 'string', 'default' => 'default'],\n"
assert old.count(anchor)==1
expected=old.replace(anchor,anchor+b"            'xse_traffic_reset_sequence' => ['type' => 'integer', 'default' => 0],\n            'obfs' => ['type' => 'string', 'default' => ''],\n            'obfs_host' => ['type' => 'string', 'default' => ''],\n",1)
assert git('show',revision+':'+adapter)==expected,'unexpected Server model adapter change'
route_edit,=config['files']['app/Http/Routes/V2/AdminRoute.php']['edits']
anchor,replacement=(route_edit[k].replace('\\','\\\\').encode() for k in ('anchor','replacement'))
old=git('show',base+':'+routes)
assert old.count(anchor)==1 and git('show',revision+':'+routes)==old.replace(anchor,replacement,1),'unexpected AdminRoute adapter change'
assert allowed<=changed,'backend delta includes unchanged files'
print('PASS runtime panel diff exactly bounded by backend overlay')
