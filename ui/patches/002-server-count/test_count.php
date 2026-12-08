<?php
// Executes the patched native fetch method using a real SQLite SQL engine.
// Framework shims isolate the read-only contract, not Laravel authentication.
namespace Illuminate\Http {
    class Request {}
}
namespace Illuminate\Support\Facades {
    class DB {
        public static \PDO $pdo;
        public static int $reads = 0;
        public static function select($sql) {
            self::$reads++;
            return self::$pdo->query($sql)->fetchAll(\PDO::FETCH_OBJ);
        }
    }
}
namespace App\Http\Controllers {
    class Controller {
        protected function success($data) { return ['data' => $data]; }
    }
}
namespace App\Models {
    #[\AllowDynamicProperties]
    class ServerMachine {
        public static function withCount($relation) {
            if ($relation !== 'servers') throw new \RuntimeException('unexpected relation');
            return new class {
                public function orderBy($column) { return $this; }
                public function get() {
                    $rows = \Illuminate\Support\Facades\DB::$pdo->query(
                        'SELECT m.*, (SELECT COUNT(*) FROM v2_server n WHERE n.machine_id=m.id) AS servers_count FROM v2_server_machine m ORDER BY m.id'
                    )->fetchAll(\PDO::FETCH_ASSOC);
                    return new class($rows) {
                        public function __construct(private array $rows) {}
                        public function map($callback) {
                            return array_map(function ($row) use ($callback) {
                                $m = new ServerMachine;
                                foreach ($row as $key=>$value) $m->$key=$value;
                                return $callback($m);
                            }, $this->rows);
                        }
                    };
                }
            };
        }
    }
}
namespace {
    use Illuminate\Support\Facades\DB;
    use App\Http\Controllers\V2\Admin\Server\MachineController;
    function config($key,$default=null) {
        return $GLOBALS['flags'][$key] ?? $default;
    }
    function check($condition,$message) {
        if (!$condition) throw new \RuntimeException($message);
    }
    function counts($rows) {
        return array_column($rows['data'],'servers_count','id');
    }
    DB::$pdo = new PDO('sqlite::memory:');
    DB::$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    DB::$pdo->exec(<<<'SQL'
CREATE TABLE v2_server_machine (id INTEGER PRIMARY KEY,name TEXT,notes TEXT,is_active INTEGER,last_seen_at INTEGER,load_status TEXT,created_at INTEGER,updated_at INTEGER);
CREATE TABLE v2_server (id INTEGER PRIMARY KEY,type TEXT NOT NULL,machine_id INTEGER,enabled INTEGER,show INTEGER);
CREATE TABLE xse_native_nodes (node_id INTEGER PRIMARY KEY,scope_id INTEGER,product_managed INTEGER,product_retired_at INTEGER);
CREATE TABLE xse_native_scopes (id INTEGER PRIMARY KEY,kind TEXT,native_machine_id INTEGER UNIQUE,enabled INTEGER);
INSERT INTO v2_server_machine VALUES
(14,'mixed',NULL,1,1,NULL,1,1),(15,'disabled',NULL,0,0,NULL,1,1),(16,'empty',NULL,1,0,NULL,1,1),(17,'ordinary',NULL,1,0,NULL,1,1);
INSERT INTO xse_native_scopes VALUES (3,'machine',14,1),(4,'machine',15,0),(5,'standalone',NULL,1),(6,'machine',99,1);
INSERT INTO v2_server VALUES
(1,'vless',14,1,1),(2,'hysteria',14,0,0),(3,'snell',14,1,1),
(53,'snell',NULL,0,0),(54,'snell',NULL,0,0),(55,'snell',NULL,0,0),
(56,'snell',14,0,0),(57,'snell',15,0,0),(58,'snell',NULL,0,0),
(59,'snell',14,0,0),(60,'snell',NULL,0,0),(61,'snell',NULL,0,0),
(62,'vless',17,1,1),(63,'snell',NULL,0,0),(64,'snell',NULL,0,0),
(65,'snell',17,0,0),(66,'vless',NULL,1,1);
INSERT INTO xse_native_nodes VALUES
(53,3,1,0),(54,3,1,0),(55,3,1,123),
(56,3,1,0),(57,3,1,0),(58,4,1,0),
(59,3,1,123),(60,5,1,0),(61,6,1,0),
(63,123,1,0),(64,3,0,0),(65,3,0,0),(999,3,1,0);
SQL);
    require $argv[1];
    $controller = new MachineController;
    $r = new \Illuminate\Http\Request;
    $flags = ['app.debug'=>false,'snell-extension.rc2_ui'=>true,
        'snell-extension.native_preview'=>true,'snell-extension.native_product_admin'=>true,
        'snell-extension.native_machine_integration'=>true];
    $actual = $controller->fetch($r);
    // 14: three directly attached non-managed nodes + four managed nonretired Snell.
    // 15: one disabled-scope inventory node; conflicting direct association does not double-count.
    check(counts($actual)===[14=>7,15=>1,16=>0,17=>2], 'mixed inventory counts: '.json_encode(counts($actual)));
    check(DB::$reads===1,'one aggregate query, not one per machine');
    check($actual['data'][0]['name']==='mixed' && $actual['data'][1]['is_active']==0,'native fields preserved');
    DB::$pdo->exec('UPDATE xse_native_nodes SET product_retired_at=111 WHERE node_id=53');
    check(counts($controller->fetch($r))[14]===6,'retired inventory excluded');
    DB::$pdo->exec('UPDATE xse_native_nodes SET scope_id=4 WHERE node_id=54');
    check(counts($controller->fetch($r))===[14=>5,15=>2,16=>0,17=>2],'scope reassignment reflected');
    foreach (['snell-extension.rc2_ui','snell-extension.native_preview','snell-extension.native_product_admin','snell-extension.native_machine_integration'] as $gate) {
        $flags[$gate]=false;
        $before=DB::$reads;
        check(counts($controller->fetch($r))===[14=>5,15=>1,16=>0,17=>2],'native fallback: '.$gate);
        check(DB::$reads===$before,'fallback must not query extension');
        $flags[$gate]=true;
    }
    $flags['app.debug']=true;
    DB::$pdo->exec('DROP TABLE xse_native_nodes; DROP TABLE xse_native_scopes');
    check(counts($controller->fetch($r))===[14=>5,15=>1,16=>0,17=>2],'debug fallback without extension schema');
    echo "PASS UI-05 real SQL mixed/draft/disabled/retired/duplicate/zero counts and native fallback\n";
}
