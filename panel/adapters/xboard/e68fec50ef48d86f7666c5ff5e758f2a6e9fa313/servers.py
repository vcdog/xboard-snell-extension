"""Version-pinned servers adapter; anchor edits preserved from R4 baseline."""

def apply(patch):
    patch('app/Models/Server.php',[
        ("    public const TYPE_MIERU = 'mieru';", "    public const TYPE_MIERU = 'mieru';\n    public const TYPE_SNELL = 'snell';"),
        ('        self::TYPE_MIERU,','        self::TYPE_MIERU,\n        self::TYPE_SNELL,'),
        ('    private const PROTOCOL_CONFIGURATIONS = [', '''    private const PROTOCOL_CONFIGURATIONS = [
        self::TYPE_SNELL => [
            'backend' => ['type' => 'string', 'default' => 'legacy'],
            'agent_id' => ['type' => 'integer', 'default' => 0],
            'version' => ['type' => 'integer', 'default' => 6],
            'mode' => ['type' => 'string', 'default' => 'default'],
            'xse_traffic_reset_sequence' => ['type' => 'integer', 'default' => 0],
            'obfs' => ['type' => 'string', 'default' => ''],
            'obfs_host' => ['type' => 'string', 'default' => ''],
            'udp_relay' => ['type' => 'boolean', 'default' => false],
            'shadow_tls' => ['type' => 'boolean', 'default' => false],
            'shadow_host' => ['type' => 'string', 'default' => ''],
            'surge' => ['type' => 'boolean', 'default' => false],
            'mihomo' => ['type' => 'boolean', 'default' => false],
        ],''')])
    patch('app/Services/ServerService.php',[
        ("return Server::where('machine_id', $machine->id)","return Server::where('machine_id', $machine->id)\n            ->where('type', '!=', 'snell')"),
        ('$servers = collect($servers)->map(function ($server) use ($user) {', '''$servers = collect($servers)->map(function ($server) use ($user) {
            if ($server->type === 'snell') {
                return \\App\\SnellExtension\\Panel::credential($server, $user);
            }'''),
        ('            return $server;\n        })->toArray();','            return $server;\n        })->filter(fn($server) => $server !== null)->values()->toArray();'),
        ("        return Server::query()\n            ->when($serverType", "        return Server::query()\n            ->where('type', '!=', 'snell')\n            ->when($serverType")])
    patch('app/Http/Controllers/V2/Admin/Server/MachineController.php',[
        ('    public function save(Request $request)\n    {', '''    public function save(Request $request)
    {
        if ($request->has('snell_enabled')) {
            return \\App\\SnellExtension\\NativeMachineAdmin::save($request, fn() => $this->saveNative($request));
        }
        return \\App\\SnellExtension\\NativeMachineAdmin::saveNativeState($request, fn() => $this->saveNative($request));
    }

    private function saveNative(Request $request)
    {'''),
        ('    public function drop(Request $request)\n    {', '''    public function drop(Request $request)
    {
        return \\App\\SnellExtension\\NativeMachineAdmin::drop($request, fn() => $this->dropNative($request));
    }

    private function dropNative(Request $request)
    {''')])
    patch('app/Http/Controllers/V2/Admin/Server/ManageController.php',[
        ('ServerService::getAllServers()->map(function ($item) {', "ServerService::getAllServers()->filter(fn($node) => $node->type !== 'snell')->values()->map(function ($item) {")])
    patch('resources/views/admin.blade.php',[
        ('  <div id="root"></div>', '''  <div id="root"></div>
  @if(config('app.debug') === false && filter_var(config('snell-extension.native_preview', false), FILTER_VALIDATE_BOOLEAN) && filter_var(config('snell-extension.native_product_admin', false), FILTER_VALIDATE_BOOLEAN))
    @include('snell-extension.product')
    @if(filter_var(config('snell-extension.native_machine_integration', false), FILTER_VALIDATE_BOOLEAN) && filter_var(config('snell-extension.native_machine_ui_preview', false), FILTER_VALIDATE_BOOLEAN))
      @include('snell-extension.machine')
    @endif
    @if(filter_var(config('snell-extension.native_machine_integration', false), FILTER_VALIDATE_BOOLEAN) && filter_var(config('snell-extension.native_node_ui_preview', false), FILTER_VALIDATE_BOOLEAN))
      @include('snell-extension.node')
    @endif
  @endif''')])
    patch('app/Http/Controllers/V2/Server/MachineController.php', [
        ("$nodes = ServerService::getMachineNodes($machine)\n            ->map(fn($node) => [\n                'id' => $node->id,\n                'type' => $node->type,\n                'name' => $node->name,\n            ])->values();",
         '$nodes = \\App\\SnellExtension\\NativeNodeKernel::discovery(ServerService::getMachineNodes($machine));'),
        ('        ServerMachineLoadHistory::create($historyData);', r'''        ServerMachineLoadHistory::create($historyData);
        try {
            \App\SnellExtension\NativeNodeKernel::observe((int)$machine->id, $request->input('node_kernels'));
        } catch (\Throwable $e) {
            // An unavailable telemetry cache must not break the native heartbeat.
            logger()->warning('Native node kernel telemetry unavailable');
        }''')])
