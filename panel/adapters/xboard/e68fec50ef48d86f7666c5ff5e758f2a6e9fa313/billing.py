"""Version-pinned billing adapter; anchor edits preserved from R4 baseline."""

def apply(patch):
    patch('app/Http/Controllers/V2/Admin/TrafficResetController.php',[
        ('            if (!$success) {', '''            if (!$success) {
            if (\\App\\SnellExtension\\NativeResetBarrier::appliesTo((int)$user->id)) {
                $barrier = \\App\\SnellExtension\\NativeResetBarrier::status((int)$user->id);
                if ($barrier['pending']) {
                    return response()->json(['status'=>'reset_pending','barrier'=>$barrier], 409);
                }
            }''')])
    patch('app/Services/TrafficResetService.php',[
        ('        $oldUpload = $user->u ?? 0;', '''        // Preview-only drain barrier. Never wait for a node inside SQL.
        if (\\App\\SnellExtension\\NativeResetBarrier::appliesTo((int)$user->id)) {
          $user = User::where('id', $user->id)->lockForUpdate()->firstOrFail();
          if (in_array($triggerSource, [TrafficResetLog::SOURCE_AUTO, TrafficResetLog::SOURCE_CRON], true) && !$user->shouldResetTraffic()) {
            return false;
          }
          if (!\\App\\SnellExtension\\NativeResetBarrier::readyLocked((int)$user->id)) {
            return false;
          }
        } elseif (\\App\\SnellExtension\\NativeCompatibleReset::appliesTo((int)$user->id)) {
          \\App\\SnellExtension\\NativeCompatibleReset::refreshLocked($user);
          if (in_array($triggerSource, [TrafficResetLog::SOURCE_AUTO, TrafficResetLog::SOURCE_CRON], true) && !$user->shouldResetTraffic()) return false;
          if ($triggerSource === TrafficResetLog::SOURCE_MANUAL && !$this->canReset($user)) return false;
        }
        $oldUpload = $user->u ?? 0;''')])
    patch('app/Services/OrderService.php',[
        ("    public function open(): void\n    {\n        $openedOrder = DB::transaction(function () {","    public function open(): void\n    {\n        $handledOrderEvent = false;\n        $openedOrder = DB::transaction(function () use (&$handledOrderEvent) {"),
        ("            $order->status = Order::STATUS_COMPLETED;","            // A configured native reset event must share the compatible\n            // user's order transaction. Keep all other native event paths.\n            if (\\App\\SnellExtension\\NativeCompatibleReset::appliesTo((int)$this->user->id)) {\n                $eventId = match ((int) $order->type) {\n                    Order::TYPE_NEW_PURCHASE => admin_setting('new_order_event_id', 0),\n                    Order::TYPE_RENEWAL => admin_setting('renew_order_event_id', 0),\n                    Order::TYPE_UPGRADE => admin_setting('change_order_event_id', 0),\n                    default => 0,\n                };\n                if ((int) $eventId === 1) {\n                    \\App\\SnellExtension\\NativeCompatibleReset::orderReset($this->user);\n                }\n                $handledOrderEvent = true;\n            }\n            $order->status = Order::STATUS_COMPLETED;"),
        ("        if ($eventId) {\n            $this->openEvent($eventId);\n        }","        if ($eventId && !$handledOrderEvent) {\n            $this->openEvent($eventId);\n        }"),
        ("Plan::PERIOD_RESET_TRAFFIC => app(TrafficResetService::class)->performReset($this->user, TrafficResetLog::SOURCE_ORDER),","Plan::PERIOD_RESET_TRAFFIC => \\App\\SnellExtension\\NativeCompatibleReset::orderReset($this->user),"),
        ("if ($this->user->expired_at === NULL || $order->type === Order::TYPE_NEW_PURCHASE)\n            app(TrafficResetService::class)->performReset($this->user, TrafficResetLog::SOURCE_ORDER);","if ($this->user->expired_at === NULL || $order->type === Order::TYPE_NEW_PURCHASE)\n            \\App\\SnellExtension\\NativeCompatibleReset::orderReset($this->user);"),
        ("private function buyByOneTime(Plan $plan)\n    {\n        app(TrafficResetService::class)->performReset($this->user, TrafficResetLog::SOURCE_ORDER);","private function buyByOneTime(Plan $plan)\n    {\n        \\App\\SnellExtension\\NativeCompatibleReset::orderReset($this->user);")])
