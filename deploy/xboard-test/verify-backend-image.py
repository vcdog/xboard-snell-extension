#!/usr/bin/env python3
"""Verify finished image bytes without executing its entrypoint."""
import hashlib
import json
from pathlib import Path, PurePosixPath
import re
import subprocess
import sys

journal=json.loads(Path(sys.argv[1]).read_text());revision,cid,work=sys.argv[2:]
assert journal['schema']==1 and journal['profile']=='rc2-node-actions-v1' and journal['state']=='applied'
assert journal['source_revision']==revision and len(journal['files'])==21
assert 'app/Http/Controllers/V2/Server/MachineController.php' in journal['files']
assert 'app/SnellExtension/NativeNodeKernel.php' in journal['files']
assert 'app/SnellExtension/NativeRuntimeTelemetry.php' in journal['files']
assert 'app/SnellExtension/NativeSubscriptionLabels.php' in journal['files']
assert 'app/SnellExtension/NativeWatchSettings.php' in journal['files']
assert {'app/SnellExtension/NativeWatchPresence.php','app/SnellExtension/NativeWatchWorker.php',
        'app/SnellExtension/Format.php','app/SnellExtension/NativeNetworkSubscription.php',
        'app/SnellExtension/NativeMaintenance.php','app/Http/Routes/V2/AdminRoute.php',
        'database/migrations/2026_12_14_000030_add_xse_machine_token.php'}<=set(journal['files'])
assert journal['base_panel_commit']=='a178e38aee27ba7d95ee69fb25383dff8aa75222'
assert re.fullmatch('[0-9a-f]{64}',journal['recipe_sha256'])
for i,(rel,record) in enumerate(journal['files'].items()):
    path=PurePosixPath(rel)
    assert not path.is_absolute() and '..' not in path.parts
    assert rel in ('app/Http/Controllers/V2/Server/MachineController.php',
                   'app/Models/Server.php','app/Http/Routes/V2/AdminRoute.php',
                   'database/migrations/2026_12_14_000030_add_xse_machine_token.php') or re.fullmatch(r'app/SnellExtension/[A-Za-z][A-Za-z0-9]*\.php',rel)
    dst=Path(work)/('backend-output-%d'%i)
    subprocess.run(['docker','cp',cid+':/www/'+rel,str(dst)],check=True,stdout=subprocess.DEVNULL)
    assert hashlib.sha256(dst.read_bytes()).hexdigest()==record['after']['sha256'],rel
print('PASS all 21 backend delta outputs verified in image')
