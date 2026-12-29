"""Offline check of the isolated P0 lab evidence. No Docker/DB access."""
from pathlib import Path
import argparse
import re


def require(value, reason):
    if not value:
        raise ValueError(reason)


def verify(folder):
    def read(name):
        return (folder / Path(name).with_suffix(".txt")).read_text(encoding="utf-8")

    def totals(log, expected):
        pairs = re.findall(r"totals \['(\d+)', '(\d+)'\]", log)
        require(pairs and all(u == d for u, d in pairs), "unexpected directional totals")
        unique = [int(u) for i, (u, _) in enumerate(pairs) if i == 0 or u != pairs[i-1][0]]
        require([n - unique[0] for n in unique] == expected, "unexpected debit progression")

    def proof(data):
        active = re.findall(r"([a-f0-9]{64})  /var/lib/xboard-node-snell/node-(\d+)/traffic-state.json", data)
        require(len(active) >= 2 and {n for h, n in active[:2]} == {"15", "16"}, "missing checkpoints")
        for digest, node in active[:2]:
            require(f"{digest}  /var/lib/xboard-node-snell/node-{node}/sealed-" in data, "archive mismatch")

    log = read("systemtest.log")
    require(log.count('"Phase":"clean"') == 2 and log.count('"Pending":0') == 4 and log.count('"Phase":"dirty"') == 2 and log.count('"Final":true') == 2, "unclean stop")
    require("ActiveState=inactive" in log and "PASS systemd restart" in log, "restart missing")
    proof(log)
    totals(log, [0, 16, 32])

    log = read("outage3.log")
    require(log.count('"Phase":"final_captured"') == 2 and log.count('"Pending":1') == 2, "offline stop")
    require("PASS reboot after offline stop" in log, "offline recovery incomplete")
    totals(log, [0, 16, 32])
    boots = re.findall(r"LAB READY ([0-9a-f-]{36})", read("system-boots.log"))
    require(len(set(boots)) >= 2, "boot identity unchanged")

    log = read("lease2.log")
    require("probe 8 1 echo failure" in log and "PASS snapshot expiry" in log, "expiry not exercised")
    require(log.count("probe 9 0 PASS") == 2, "sibling unavailable")
    pids = re.findall(r"'(\d+)': '9'", log)
    require(len(pids) >= 3 and len(set(pids)) == 1, "sibling PID changed")
    totals(log, [0, 32])

    log = read("capacity.log")
    require("PASS capacity replay" in log, "capacity recovery incomplete")
    totals(log, [0, 8, 16, 24])
    events = re.findall(r"(?m)^(\d+) settle 8 (507|200 200) ([a-f0-9]+)$", read("ctrl2.log"))
    failed = [i for i, (_, code, _) in enumerate(events) if code == "507"]
    require(len(failed) == 1 and failed[0]+1 < len(events), "missing or repeated 507")
    first, second = events[failed[0]:failed[0]+2]
    require(first[2] == second[2] and int(second[0])-int(first[0]) >= 60, "changed report or rapid retry")

    log = read("long3.log")
    require("PASS 300s real outage" in log, "long outage not complete")
    totals(log, [0, 48])
    for node in (15, 16):
        attempts = re.findall(rf"(\d+) probe {node} (\d+)", log)
        require([code for _, code in attempts] == ["0", "0", "1", "0"], "unexpected outage probes")
        require(int(attempts[-1][0])-int(attempts[0][0]) >= 290, "outage too short")
    require(float(re.search(r"RTO ([\d.]+)", log)[1]) <= 120, "RTO exceeded")
    multi = read("multi")
    totals(multi, [0, 128, 512])
    echoes = re.findall(r"\((\d+), (\d+), (\d+)\)", multi)
    nodes = {"8", "9", "15", "16"}
    require(len(echoes) == 64 and all(code == "0" for _, code, _ in echoes)
            and all(sum(i == node for i, _, _ in echoes) == 16 for node in nodes),
            "missing concurrent echo")
    reports = {}
    for line in read("settle4").splitlines():
        _, op, node, upstream, delivered, key = line.split()
        require(op == "settle" and node in nodes and re.fullmatch("[a-f0-9]{16}", key), "invalid settle evidence")
        reports.setdefault((node, key), []).append((upstream, delivered))
    ack = ("200", "200")
    histories = list(reports.values())
    require(len(histories) == 77 and histories.count([ack]) == 25
            and histories.count([("200", "503"), ack]) == 48
            and histories.count([("500", "500")] * 9 + [ack]) == 4,
            "unexpected replay sequence")
    dual = read("dual")
    totals(dual, [0, 32, 96])
    restored = re.findall(r"^restored (\d+) (\d+\.\d+)$", dual, re.M)
    require(len(restored) == 4 and {i for i, _ in restored} == nodes
            and all(0 < float(t) <= 120 for _, t in restored), "dual recovery incomplete")
    rows = read("billing4").splitlines()
    require(rows[1].split() == ["123"] * 3 + ["976", "976", "123"]
            and rows[3].split() == ["14", "976", "976"]
            and rows[4].split() == ["15", "0", "0"], "SQL discrepancy")
    require(re.findall(r"^PASS_(\w+)$", read("inst2"), re.M) ==
            ["upgrade_pair", "empty_rollback", "interrupted_operation", "downgrade_refused"],
            "installer evidence incomplete")
    for fixture, names in [("round4", ["MachineStateFormatReadOnly", "MachineSettlementIsolationWire",
                                       "HAFiveNodeWire", "HASixteenNodeWire", "HAWithdrawnReplayWire"]),
                           ("watch4", ["HAWatchOutageWire"])]:
        data = read(fixture)
        require(data.endswith("\nPASS\n") and all("--- PASS: Test" + n + " (" in data for n in names),
                "missing wire result")
    print("PASS two Machines, ACK loss, SQL, installer, withdrawn replay and WSS outage")
    latest = read("multi5")
    totals(latest, [0, 128, 512])
    rounds = re.findall(r"^\d+ \[(.*)\]$", latest, re.M)
    require(len(rounds) == 16, "missing candidate rounds")
    for group in rounds:
        require(re.findall(r"\((\d+), 0, \d+\)", group) == ["8", "9", "15", "16"],
                "candidate probe failed")
    dual = read("dual5")
    restored = re.findall(r"^restored (\d+) (\d+\.\d+)$", dual, re.M)
    require(len(restored) == 4 and {i for i, _ in restored} == nodes
            and all(0 < float(t) <= 120 for _, t in restored), "candidate RTO")
    require("PASS both Machines recovered" in dual and "verified 1584" in dual
            and len(re.findall(r"\(\d+, 1, \d+\)", dual)) == 4, "lease or final SQL failure")
    histories = {}
    for line in read("settle5").splitlines():
        _, op, node, upstream, delivered, key = line.split()
        require(op == "settle" and node in nodes and re.fullmatch("[a-f0-9]{16}", key),
                "invalid candidate trace")
        histories.setdefault((node, key), []).append((upstream, delivered))
    require(len(histories) == 79 and sum(h == [("200", "503"), ack] for h in histories.values()) == 49
            and sum(h[0] == ("500", "500") for h in histories.values()) == 4
            and all(h[-1] == ack and h.count(ack) == 1 for h in histories.values()),
            "candidate replay trace")
    wire = read("wire5")
    require(wire.endswith("\nPASS\n") and "8 concurrent socket requests" in wire
            and "second writer excluded" in wire and "global marker blocked restart" in wire,
            "writer fencing evidence missing")
    power = read("power5")
    totals(power, [0, 8])
    lines = power.splitlines()
    require("PASS cross boot:" in power and "PASS replay x2 by service UID" in power
            and lines[-2] in lines[1] and re.fullmatch("[0-9a-f]{16}", lines[-2])
            and len(re.findall(r"[0-9a-f]{64}", lines[1])) == 2,
            "frozen report or checkpoint proof missing")
    require("204 204 204 1600 1600 204" in " ".join(power.split())
            and "14 1600 1600 15 0 0" in " ".join(power.split()), "candidate SQL mismatch")
    print("PASS candidate concurrent replay, writer exclusion, crash fencing and dual Machine RTO")
    guest = read("ext6")
    require(guest.count("remounted ext4 before recovery") == 15 and "GUEST_RESULT 0" in guest
            and "Power down" in guest, "ext4 proof incomplete")
    for site in ("file_sync", "rename", "directory_sync"):
        for case in ["UAT-16-" + site] + [
                f"{site}-{step}-kill={kill}" for step in (1, 2) for kill in ("true", "false")]:
            require(guest.count("--- PASS: TestHAFaultOverlay/" + case + " (") == 1,
                    "missing disk fault " + case)
    quota = read("strict6")
    require(all(line in quota.splitlines() for line in (
        "6\t13\t13", "7\t15\t15", "14\t33\t39", "15\t14\t19", "41\t58",
        "PASS two real runtime drain ACKs persisted",
        "PASS exactly two clean handoffs including the withheld reset restart; copied checkpoint denied",
        "PASS withheld reset restart transfers only the unblocked reservation",
    )), "quota handoff or debit mismatch")
    variants = read("versions6").split("PAIR ")[1:]
    require([row.splitlines()[0] for row in variants] == ["nn", "no", "on", "oo", "rolling"],
            "missing panel/Node pair")
    for row in variants:
        require("128 settlement requests" in row and "unchanged historical counters" in row
                and "--- PASS: TestM6RealLaravelMachineSupervisor16Nodes" in row,
                "incomplete 16-child supervisor test")
    require(all(item in variants[-1] for item in (
        "legacy inventory without lease", "authenticated candidate lease 2 60",
        "inject one inventory 503", "authenticated candidate lease 4 60",
    )), "missing panel switch evidence")
    timing = read("timing6").split("PAIR ")[1:]
    require([row.splitlines()[0] for row in timing] == ["oo", "nn"], "timing samples missing")
    for case in timing:
        require("PASS unique, matched, charged [128, 128, 128, 128] 512/512 control 0/0" in case,
                "accounting totals missing")
        for op in ("snapshot", "settle"):
            values = re.findall(r"^" + op + r" N p50 p95 max us (\d+) (\d+) (\d+) (\d+)$", case, re.M)
            require(len(values) == 1, "timing summary missing")
            count, median, p95, maximum = map(int, values[0])
            require(count >= (128 if op == "settle" else 16) and 0 < median <= p95 <= maximum,
                    "invalid timing summary")
    print("PASS ext4, quota handoff, four version pairs, interrupted rollout and SQL totals")
    print("PASS local lab evidence: systemd, outage stop, snapshot expiry, capacity, 300s outage")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("folder", type=Path)
    verify(parser.parse_args().folder)
