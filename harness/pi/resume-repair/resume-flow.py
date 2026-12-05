"""Render the selective Pi resume repair flow; see README.md for the source trace."""
from pathlib import Path

from diagrams import Diagram, Edge, Node

with Diagram(
    "Selective Pi resume repair | existing implementation\n"
    "Dotted arrows: runtime steps and outcomes",
    filename=str(Path(__file__).with_suffix("")),
    outformat="png", show=False, direction="TB",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "16", "labelloc": "t", "pad": "0.2", "dpi": "120",
                "splines": "spline", "nodesep": "0.3", "ranksep": "0.45"},
    node_attr={"fontname": "DejaVu Sans", "shape": "box", "style": "rounded", "labelloc": "c",
               "width": "0", "height": "0.4", "fixedsize": "false", "margin": "0.14,0.08"},
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "10", "style": "dotted"},
):
    resume = Node("Pi: exact session resume or compaction", nodeid="resume")
    spend = Node("Fight: fight_resume_repair\nConfirm spent record in Pi storage", nodeid="spend")
    read = Node("Pi: executeTool(read or grep)\nNative admission for each exact source", nodeid="read")
    recheck = Node("Fight: recheck every source\nand the current checkout", nodeid="recheck")
    hold = Node("Held\nNo excerpts returned by repair", nodeid="held")
    evidence = Node("Evidence only\nRevalidate before use", nodeid="evidence")

    resume >> Edge(label="1. Identify one evidence gap") >> spend
    spend >> Edge(label="2. Spent record confirmed") >> read
    read >> Edge(label="3. Bounded excerpts available") >> recheck
    recheck >> Edge(label="4. Stable within the deadline") >> evidence
    spend >> Edge(label="Allowance unverified or spent") >> hold
    read >> Edge(label="Denied, unavailable or expired") >> hold
    recheck >> Edge(label="Changed, expired or over budget") >> hold
