"""Render the existing Pi Audit Runs report flow; see README.md for source traces."""
from pathlib import Path

from diagrams import Diagram, Edge, Node

REVISION = "8ac0d12a7050400bc45be3e1aae59d9256c010f6"


def step(label, **attributes):
    return Edge(label=label, style="dotted", color="#185b9d", fontcolor="#185b9d", **attributes)


with Diagram(
    "Pi Audit Runs report flow | existing implementation\n"
    f"Source: {REVISION}\n"
    "Dotted arrow: runtime interaction or returned result. Team path only.",
    filename=str(Path(__file__).with_suffix("")), outformat="png", show=False, direction="TB",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "17", "bgcolor": "white", "pad": "0.3",
                "nodesep": "0.45", "ranksep": "0.5", "splines": "spline"},
    node_attr={"shape": "box", "style": "rounded,filled", "fillcolor": "white", "fontname": "DejaVu Sans",
               "fontsize": "13", "fontcolor": "#17212b", "color": "#526474", "labelloc": "c",
               "width": "2.35", "height": "0.64", "fixedsize": "false"},
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "11"},
):
    command = Node("Fight Pi extension\n/fight-audit-runs team", nodeid="command")
    explorers = Node("Bundled Pi engine\n1–4 Terra explorers", nodeid="explorers")
    reviewer = Node("Bundled Pi engine\nSol citation reviewer", nodeid="reviewer")
    coordinator = Node("Bundled Pi engine\nSol coordinator", nodeid="coordinator")
    result = Node("Fight Pi extension\nPartial or final result", nodeid="result")
    entry = Node("Owning Pi session\nTUI-only report entry", nodeid="entry")
    viewer = Node("Fight Pi extension\n/fight-audit-runs show", nodeid="viewer")

    command >> step("1. Assign separate questions") >> explorers
    explorers >> step("2. Check labels, then reconcile") >> reviewer
    reviewer >> step("3. Synthesize") >> coordinator
    coordinator >> step("4a. Return synthesis") >> result
    explorers >> step("4b. If stopped here,\nkeep completed handoffs") >> result
    result >> step("5. Append once and display") >> entry
    entry >> step("6. Read saved report on demand (no dispatch)") >> viewer
