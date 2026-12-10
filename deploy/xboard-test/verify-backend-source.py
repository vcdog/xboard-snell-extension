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
allowed={'panel/files/'+rel for rel in config['files'] if rel.startswith('app/SnellExtension/')}
allowed.add(adapter)
changed=set(git('diff','--name-only',base,revision,'--','panel','deploy/xboard-test/Dockerfile').decode().splitlines())
assert all(path in allowed or path.startswith('panel/tests/') for path in changed),'unreviewed runtime panel change'
old=git('show',base+':'+adapter)
anchor=b"            'mode' => ['type' => 'string', 'default' => 'default'],\n"
assert old.count(anchor)==1
expected=old.replace(anchor,anchor+b"            'xse_traffic_reset_sequence' => ['type' => 'integer', 'default' => 0],\n",1)
assert git('show',revision+':'+adapter)==expected,'unexpected Server model adapter change'
assert set(allowed)-{adapter}<=changed,'backend delta includes unchanged namespace files'
print('PASS runtime panel diff exactly bounded by backend overlay')
