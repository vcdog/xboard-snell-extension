import importlib.util
import hashlib
import json
from pathlib import Path
import tempfile
import unittest
from unittest import mock

ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location('backend_overlay',ROOT/'deploy/xboard-test/backend-overlay.py')
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)

class BackendOverlay(unittest.TestCase):
    def setUp(self):
        self.temp=tempfile.TemporaryDirectory();self.addCleanup(self.temp.cleanup)
        self.base=Path(self.temp.name);self.root=self.base/'root';self.source=self.base/'source'
        self.root.mkdir();self.source.mkdir();(self.root/'artisan').write_text('<?php')
        self.old=b'<?php // OLD\n';self.new=b'<?php // NEW\n'
        self.files=['app/Models/Server.php','app/SnellExtension/Existing.php','app/SnellExtension/Added.php']
        for rel in self.files[:2]:
            p=self.root/rel;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(self.old)
        for rel in self.files[1:]:
            p=self.source/rel;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(self.new)
        self.config={'schema':1,'profile':m.PROFILE,'base_panel_commit':m.PIN,'files':{
            self.files[0]:{'kind':'replace','before_sha256':m.sha(self.old),'edits':[{'anchor':'OLD','replacement':'NEW'}]},
            self.files[1]:{'kind':'copy','before_sha256':m.sha(self.old)},
            self.files[2]:{'kind':'copy','before_sha256':None}}}
        self.manifest=self.base/'manifest.json';self.manifest.write_text(json.dumps(self.config))
    def plan(self):return m.plan(self.root,self.source,m.manifest(self.manifest),'a'*40)
    def installed(self):
        outputs,journal=self.plan();m.apply(self.root,outputs,journal);return journal
    def test_plan_is_read_only_and_bound_to_source(self):
        outputs,j=self.plan();self.assertFalse(m.state_dir(self.root).exists())
        self.assertEqual((self.root/self.files[0]).read_bytes(),self.old)
        self.assertEqual(outputs[self.files[0]],self.new)
        (self.source/self.files[2]).write_bytes(b'<?php // another\n')
        self.assertNotEqual(self.plan()[1]['recipe_sha256'],j['recipe_sha256'])
    def test_apply_status_refuse_repeat_and_rollback(self):
        self.installed();self.assertEqual(m.status(self.root)['state'],'applied')
        for rel in self.files:self.assertEqual((self.root/rel).read_bytes(),self.new)
        with self.assertRaisesRegex(ValueError,'already exists'):self.plan()
        m.rollback(self.root);self.assertEqual(m.status(self.root),{'state':'unmanaged'})
        for rel in self.files[:2]:self.assertEqual((self.root/rel).read_bytes(),self.old)
        self.assertFalse((self.root/self.files[2]).exists())
    def test_fingerprint_and_anchor_drift_fail_before_write(self):
        (self.root/self.files[0]).write_bytes(self.old+b' ')
        with self.assertRaisesRegex(ValueError,'fingerprint'):self.plan()
        self.assertFalse(m.state_dir(self.root).exists())
        (self.root/self.files[0]).write_bytes(self.old)
        self.config['files'][self.files[0]]['edits'][0]['anchor']='MISSING'
        self.manifest.write_text(json.dumps(self.config))
        with self.assertRaisesRegex(ValueError,'not unique'):self.plan()
    def test_symlink_source_and_unsafe_target_refused(self):
        p=self.source/self.files[2];p.unlink();p.symlink_to(self.source/self.files[1])
        with self.assertRaisesRegex(ValueError,'symlink'):self.plan()
        self.config['files']['../private']=self.config['files'].pop(self.files[2])
        self.manifest.write_text(json.dumps(self.config))
        with self.assertRaisesRegex(ValueError,'unexpected backend target'):m.manifest(self.manifest)
    def test_partial_write_is_restored(self):
        outputs,journal=self.plan();write=m.tx.atomic_write
        def failure(path,data,meta):
            if path==self.root/self.files[2]:raise OSError('injected')
            return write(path,data,meta)
        with mock.patch.object(m.tx,'atomic_write',side_effect=failure):
            with self.assertRaises(OSError):m.apply(self.root,outputs,journal)
        self.assertEqual(m.status(self.root)['state'],'failed-rolled-back')
        for rel in self.files[:2]:self.assertEqual((self.root/rel).read_bytes(),self.old)
        self.assertFalse((self.root/self.files[2]).exists())
        m.rollback(self.root);self.assertFalse(m.state_dir(self.root).exists())
    def test_corrupt_backup_blocks_all_restoration(self):
        self.installed();backup=m.state_dir(self.root)/'original'/self.files[0]
        backup.write_bytes(b'corrupt')
        with self.assertRaisesRegex(ValueError,'backup corrupt'):m.rollback(self.root)
        for rel in self.files:self.assertEqual((self.root/rel).read_bytes(),self.new)
    def test_output_drift_not_overwritten(self):
        self.installed();p=self.root/self.files[2];p.write_bytes(b'outside changes')
        self.assertEqual(m.status(self.root)['state'],'drifted')
        with self.assertRaisesRegex(ValueError,'output drift'):m.rollback(self.root)
        self.assertEqual(p.read_bytes(),b'outside changes')
    def test_lint_failure_leaves_no_journal(self):
        argv=['backend-overlay.py',str(self.root),'--source',str(self.source),'--manifest',str(self.manifest),'--revision','a'*40,'--apply']
        with mock.patch('sys.argv',argv),mock.patch.object(m.subprocess,'run',return_value=mock.Mock(returncode=1)):
            with self.assertRaisesRegex(ValueError,'PHP lint'):m.main()
        self.assertFalse(m.state_dir(self.root).exists())
        self.assertEqual((self.root/self.files[0]).read_bytes(),self.old)
    def test_checked_in_manifest_is_restricted_and_fingerprints_well_formed(self):
        actual=m.manifest(ROOT/'deploy/xboard-test/node-actions-overlay.lock.json')
        self.assertEqual(len(actual['files']),27)
        self.assertEqual(actual['files']['app/SnellExtension/NativeRuntimeTelemetry.php']['before_sha256'],
                         'e05ddf6fde28a5539448654088eaf5fd6c616849a98e93c5b15039c5bc17d003')
        self.assertEqual(sum(e['before_sha256'] is None for e in actual['files'].values()),12)
        self.assertIsNone(actual['files']['app/SnellExtension/NativeNodeKernel.php']['before_sha256'])
        self.assertIsNone(actual['files']['database/migrations/2026_12_22_000031_create_xse_native_node_detach.php']['before_sha256'])
        self.assertIsNone(actual['files']['database/migrations/2026_12_24_000032_create_xse_native_lifecycle_events.php']['before_sha256'])
        self.assertIsNone(actual['files']['app/SnellExtension/NativeNodeDetach.php']['before_sha256'])
        controller=actual['files']['app/Http/Controllers/V2/Server/MachineController.php']
        self.assertEqual(controller['before_sha256'],'f9c08df98dd4d6fe59eb6f5993cd58b09e5a6463fd17017ba7ec05904633c474')
        self.assertEqual(len(controller['edits']),2)
        self.assertIsNone(actual['files']['app/SnellExtension/NativeSubscriptionLabels.php']['before_sha256'])
        self.assertIsNone(actual['files']['app/SnellExtension/NativeWatchSettings.php']['before_sha256'])
        self.assertIsNone(actual['files']['app/SnellExtension/NativeWatchPresence.php']['before_sha256'])
        self.assertEqual(actual['files']['app/SnellExtension/NativeWatchWorker.php']['before_sha256'],
                         '2252df7f979d209ee6a437f52d02f160bb8b4e6e05d19f169899472413500f58')
        self.assertIn('database/migrations/2026_12_14_000030_add_xse_machine_token.php',actual['files'])
        edit,=actual['files']['app/Http/Routes/V2/AdminRoute.php']['edits']
        self.assertEqual(edit['replacement'].count('/machine/credential'),1)
        self.assertEqual(edit['replacement'].count('/snell/product/watch'),2)
        self.assertEqual(edit['replacement'].count('/snell/product/subscription-labels'),2)
        self.assertEqual(edit['replacement'].count('/snell/product/node-kernels'),2)
        self.assertTrue(edit['replacement'].startswith(edit['anchor']))

if __name__=='__main__':unittest.main()
