"""Render the Wayfinder ticket creation path traced in README.md."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

OUTPUT = Path(__file__).with_suffix("")
FLOW = {"style": "dotted", "color": "#185b9d", "fontcolor": "#185b9d"}

with Diagram(
    "Wayfinder ticket creation | existing implementation\n"
    "Dotted arrows: runtime calls in order\nSource revision and actor/rollback limits: README.md",
    filename=str(OUTPUT),
    outformat="png",
    show=False,
    direction="TB",
    graph_attr={
        "fontname": "DejaVu Sans", "bgcolor": "white", "dpi": "120",
        "pad": "0.25", "ranksep": "0.55", "nodesep": "0.3",
    },
    node_attr={
        "shape": "box", "style": "rounded,filled", "fillcolor": "white",
        "fontname": "DejaVu Sans", "fontsize": "11", "fixedsize": "false",
        "height": "0.65", "width": "1.6", "labelloc": "c",
    },
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "10"},
):
    with Cluster("HTTP adapter"):
        action = Node("CreateWayfinderTicketAction\nPermission and Project scope first", nodeid="action")
    with Cluster("Application"):
        handler = Node("CreateWayfinderTicketHandler", nodeid="handler")
        publish = Node("EventDispatcher", nodeid="dispatcher")
    with Cluster("Handler transaction | shared PostgreSQL connection"):
        project = Node("ProjectRepository\nActive Project lock", nodeid="project")
        repository = Node("PostgresWayfinderRepository\nParent lock, WF counter, event, payload and current state", nodeid="repo")
        audit = Node("PostgresWayfinderCreationAudit\nRequired audit row", nodeid="audit")

    action >> Edge(label="1  Dispatch command via configured bus", **FLOW) >> handler
    handler >> Edge(label="2  Lock active Project", **FLOW) >> project
    handler >> Edge(label="3  Lock parent, allocate and add ticket", **FLOW) >> repository
    handler >> Edge(label="4  Record required audit", **FLOW) >> audit
    handler >> Edge(label="5  Dispatch same event after commit", **FLOW) >> publish
