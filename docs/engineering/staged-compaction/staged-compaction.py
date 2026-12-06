"""Render Fight's native compaction boundary; see README.md for traces."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

REVISION = "99f38f4030e1e6b32dc01cbf8f45193077fe0e46"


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
    owners = Node("Current operation and policy owners\nContinuation remains unresolved until checked", nodeid="owners")

    timing >> call("A1: explicit early request at final idle") >> compaction
    compaction >> call("A2: save successful checkpoint") >> history
    history >> call("B1: recover attempts across tree moves") >> timing
    history >> call("B2: inspect active checkpoint and question") >> question
    question >> call("B3: return evidence, not permission") >> owners
