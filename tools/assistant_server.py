"""Opt-in, local-only MCP tools. The operator sets the installation and exact exposed capabilities."""
import argparse
import json
from pathlib import Path
import subprocess

COMMANDS = {
    "requirements": ("doctor", ()),
    "storage": ("doctor", ("zip", "zlib", "storage", "free", "busy")),
    "progress": ("status", ("phase", "paused", "files", "done", "total", "bytes", "checked")),
    "recovery": ("history-status", ("generations", "next")),
}
PHASES = {"idle", "scan", "review", "capture", "verify", "database", "package", "ready"}


def query(site, user, name, run=subprocess.run):
    verb, visible = COMMANDS[name]
    try:
        response = run(["wp", "--path=" + str(site), "--user=" + str(user), "siteskiff", verb],
                       capture_output=True, check=True, stdin=subprocess.DEVNULL, timeout=45)
        data = json.loads(response.stdout)
        safe = {key: data[key] for key in visible if key in data and type(data[key]) in (bool, int)}
        if name == "requirements" and isinstance(data.get("checks"), dict):
            for feature in ("snapshot", "portable", "upload", "peer_pull", "encrypted_export", "drive", "selective_cli"):
                entry = data["checks"].get(feature)
                if isinstance(entry, dict) and type(entry.get("passed")) is bool:
                    safe[feature] = entry["passed"]
        if "phase" in visible and data.get("phase") in PHASES:
            safe["phase"] = data["phase"]
        if name == "recovery" and isinstance(data.get("drill"), dict):
            safe["drill"] = {k: data["drill"][k] for k in ("ok", "at", "ms", "files", "bytes")
                             if type(data["drill"].get(k)) in (bool, int)}
        return safe or {"error": "unavailable"}
    except (ValueError, TypeError, KeyError, OSError, subprocess.SubprocessError, AttributeError):
        return {"error": "unavailable"}


def server(site, user, allow):
    from mcp.server.fastmcp import FastMCP
    if not allow or not set(allow) <= set(COMMANDS) or user < 1 or not site.is_absolute() or \
            site.resolve() != site or not (site / "wp-load.php").is_file():
        raise ValueError("Choose one local installation, operator and permitted commands")
    app = FastMCP("SiteSkiff")

    def register(name):
        def read() -> dict:
            return query(site, user, name)
        app.add_tool(read, name="siteskiff_" + name, description="Read redacted " + name + " status only.")

    for capability in sorted(set(allow)):
        register(capability)
    return app


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--path", type=Path, required=True)
    parser.add_argument("--user", type=int, required=True)
    parser.add_argument("--allow", choices=COMMANDS, action="append", required=True)
    options = parser.parse_args()
    server(options.path, options.user, options.allow).run(transport="stdio")
