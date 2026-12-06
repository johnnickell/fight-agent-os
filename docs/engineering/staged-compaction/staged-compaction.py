"""Render Fight's native compaction boundary; see README.md for traces."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

REVISION = "d3e326f796cd318637d4ff0221ae70ba82f48345"


def call(label):
    return Edge(label=label, style="dotted", color="#185b9d", fontcolor="#185b9d")


with Diagram(
    "Staged compaction | existing implementation\n"
    f"Source: {REVISION}\n"
    "Dotted arrow: runtime interaction | A: timing | B: recovery",
    filename=str(Path(__file__).with_suffix("")), outformat="png", show=False, direction="TB",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "15", "pad": "0.3", "dpi": "110", "splines": "spline"},
    node_attr={"fontname": "DejaVu Sans", "fontsize": "11", "shape": "box", "fixedsize": "false", "height": "0.6", "labelloc": "c"},
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "10"},
):
    with Cluster("Fight Harness | no automatic initiator"):
        timing = Node("compaction-status.ts\nHold tiers unless native boundary aligns", nodeid="timing")
        question = Node("compaction-questions.ts\nCheck exact reply, lineage and bounded governing evidence", nodeid="question")
    with Cluster("Native Pi | one session"):
        compaction = Node("Pi compaction\nAutomatic check or explicit early request", nodeid="native")
        history = Node("SessionManager\nCheckpoint and attempt entries", nodeid="history")
    agent = Node("Agent\nHold dependent work while evidence is missing", nodeid="agent")
    owners = Node("Current operation and policy owners", nodeid="owners")

    timing >> call("A1: explicit early request at final idle") >> compaction
    compaction >> call("A2: save successful checkpoint") >> history
    compaction >> call("A3: report known manual failure, even before preparation") >> timing
    timing >> call("A4: no summary promised; unknown owned outcome stays held") >> agent
    history >> call("B1: verify private file and complete history; hold on mismatch") >> timing
    history >> call("B2: verify private history, active checkpoint and question") >> question
    question >> call("B3: return evidence, not permission") >> agent
    agent >> call("B4: consult owners before dependent action") >> owners
