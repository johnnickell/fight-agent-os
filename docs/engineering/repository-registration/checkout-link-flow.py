"""Render the confirmed checkout flow; see README.md for revision-linked traces."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

REVISION = "ed1e054e20981ad1a9571f636e5f65fc541c1067"

with Diagram(
    "Confirm a checkout link | existing implementation\n"
    f"Source: {REVISION}\n"
    "Dotted arrows: ordered runtime calls or data (not static dependencies)\n"
    "Separate list/designation entries and detailed audit/error paths are omitted.",
    filename=str(Path(__file__).with_suffix("")),
    outformat="png",
    show=False,
    direction="TB",
    graph_attr={
        "fontname": "DejaVu Sans", "fontsize": "16", "bgcolor": "white",
        "pad": "0.3", "nodesep": "0.45", "ranksep": "0.65", "dpi": "120", "splines": "spline",
    },
    node_attr={
        "shape": "box", "style": "rounded,filled", "fillcolor": "white",
        "fontname": "DejaVu Sans", "fontsize": "12", "fontcolor": "#17212b",
        "color": "#526474", "fixedsize": "false", "labelloc": "c", "height": "0.55",
    },
    edge_attr={"style": "dotted", "fontname": "DejaVu Sans", "fontsize": "10", "color": "#185b9d"},
):
    with Cluster("HTTP adapter | independently admitted entries", graph_attr={"bgcolor": "#eef4fa"}):
        preview = Node("PreviewCheckoutLinkAction\nStep 4 returns a read-only proposal", nodeid="preview")
        confirm = Node("LinkCheckoutAction\nExplicit human confirmation", nodeid="confirm")

    with Cluster("Application | configured buses and handlers", graph_attr={"bgcolor": "#eff8ee"}):
        query = Node("PreviewCheckoutLinkHandler", nodeid="query")
        link = Node("LinkCheckoutHandler", nodeid="link")
        inspect = Node("InspectCheckoutLink\nBind or verify expiring consent", nodeid="inspect")
        events = Node("CheckoutLinked / WorktreeLinked\nSuccess events after commit", nodeid="events")

    with Cluster("Installation adapter | verified read-only bind", graph_attr={"bgcolor": "#eef4fa"}):
        observe = Node("ApprovedRootCheckoutObserver\nHost locators + mount and Git facts", nodeid="observe")

    with Cluster("Persistence adapters | one PostgreSQL transaction", graph_attr={"bgcolor": "#fff7e6"}):
        write = Node("PostgresCheckoutRepository\nPostgresWorktreeRepository\nPostgresCheckoutLinkAudit", nodeid="write")

    preview >> Edge(label="1. QueryBus (indirect)") >> query
    query >> Edge(label="2. Preview evidence") >> inspect
    inspect >> Edge(label="3 and 6. Observe via CheckoutObserver") >> observe
    confirm >> Edge(label="5. CommandBus (indirect)") >> link
    link >> Edge(label="6. Recheck exact consent; refuse drift") >> inspect
    link >> Edge(label="7. Check claims, then commit links and audit") >> write
    link >> Edge(label="8. After commit: dispatch success events") >> events
