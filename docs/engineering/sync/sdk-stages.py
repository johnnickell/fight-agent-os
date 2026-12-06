"""Render the accepted-work Sync dispatch path."""
from pathlib import Path

from diagrams import Diagram, Edge, Node

with Diagram(
    "Sync stages on the shared SDK engine", direction="TB", outformat="png",
    filename=str(Path(__file__).with_suffix("")), show=False,
    graph_attr={"bgcolor": "white", "fontname": "DejaVu Sans", "pad": "0.25"},
    node_attr={"shape": "box", "style": "rounded", "fixedsize": "false",
               "fontname": "DejaVu Sans", "margin": "0.18", "labelloc": "c"},
    edge_attr={"style": "dotted", "fontname": "DejaVu Sans", "fontsize": "11"},
):
    coordinator = Node("Sync coordinator\nAccepted TASK, original reports, existing PR", nodeid="sync")
    engine = Node("fight_build_stage\nprepareStage / syncScope / runStage", nodeid="engine")
    engineer = Node("Fresh Engineer\nIntegrate or verify existing merge", nodeid="engineer")
    land = Node("Fresh Land\nUpdate same PR or verify prior push", nodeid="land")
    coordinator >> Edge(label="1. Request Engineer, then Land after verified handoff") >> engine
    engine >> Edge(label="2. Bind accepted work") >> engineer
    engine >> Edge(label="3. Bind verified candidate and live PR") >> land
    Node("Dotted arrows show runtime requests.\nWorker settlement alone cannot authorize publication.",
         nodeid="legend", shape="note", fontsize="10")
