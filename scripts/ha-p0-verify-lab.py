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
    print("PASS local lab evidence: systemd, outage stop, snapshot expiry, capacity, 300s outage")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("folder", type=Path)
    verify(parser.parse_args().folder)
