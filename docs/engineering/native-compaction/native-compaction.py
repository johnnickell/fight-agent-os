"""Render the native compaction and continuation view traced in README.md."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

REVISION = "ad129a842a12cd03c901b5031e5a9fd7a92c824f"


def step(label):
    return Edge(label=f"    {label}", style="dotted", color="#185b9d", fontcolor="#185b9d")


with Diagram(
    "Continue after compaction | existing implementation\n"
    f"Source: {REVISION}\n"
    "Dotted arrows: ordered continuation steps, not code dependencies",
    filename=str(Path(__file__).with_suffix("")), outformat="png", show=False, direction="TB",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "15", "pad": "0.3", "dpi": "110", "labelloc": "t"},
    node_attr={"fontname": "DejaVu Sans", "fontsize": "11", "shape": "box", "fixedsize": "false", "height": "0.55", "labelloc": "c"},
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "10"},
):
    with Cluster("Native Pi | same session file"):
        compact = Node("Pi compaction\nAutomatic or /compact", nodeid="compact")
        history = Node("Private Pi session history\nOriginal messages and summary", nodeid="history")
    reads = Node("Continuing agent | ordinary native reads\nRecover the question; reread TASK and run evidence", nodeid="reads")
    owners = Node("Current request and existing effect owners\nCheck limits, checkout, reports and settled effects", nodeid="owners")
    next_action = Node("Continue independent authorized work\nHold dependent work; never replay a settled effect", nodeid="next")

    compact >> step("1. Save result; keep history") >> history
    history >> step("2. Reopen exact session and read evidence") >> reads
    reads >> step("3. Confirm, do not infer permission") >> owners
    owners >> step("4. Act only on verified authority and facts") >> next_action
