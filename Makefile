.PHONY: test build dist

test:
	go test ./... -count=1 -cover
	go vet ./...
	find panel/files -name '*.php' -print0 | xargs -0 -n1 php -l
	php panel/tests/format_test.php
	php panel/tests/subscription_labels_test.php
	php panel/tests/r5_subscription_test.php
	php panel/tests/node_traffic_period_test.php
	php panel/tests/traffic_report_test.php
	php panel/tests/build_version_test.php
	php panel/tests/watch_presence_test.php
	php panel/tests/watch_settings_test.php
	php panel/tests/shadowtls_quality_test.php
	python3 tests/test_patch.py
	python3 tests/test_upstream_watch.py
	python3 tests/test_m6_release_gate.py
	python3 tests/test_r5_closeout.py
	python3 tests/test_rc2_backend_overlay.py
	node --check panel/files/public/snell-extension/app.js
	node --check panel/files/public/snell-extension/product.js
	node --test panel/tests/product_ui_test.cjs
	node --check panel/files/public/snell-extension/machine.js
	node --test panel/tests/machine_ui_test.cjs
	node --check panel/files/public/snell-extension/node.js
	node --test panel/tests/node_ui_test.cjs
	bash -n deploy/install.sh
	sh -n deploy/snellctl

build:
	mkdir -p bin
	CGO_ENABLED=0 go build -trimpath -ldflags='-s -w' -o bin/xboard-snell-agent ./agent

dist:
	mkdir -p dist
	CGO_ENABLED=0 GOOS=linux GOARCH=amd64 go build -trimpath -ldflags='-s -w' -o dist/xboard-snell-agent-linux-amd64 ./agent
	CGO_ENABLED=0 GOOS=linux GOARCH=arm64 go build -trimpath -ldflags='-s -w' -o dist/xboard-snell-agent-linux-arm64 ./agent
	cd dist && sha256sum xboard-snell-agent-linux-* > SHA256SUMS.txt
