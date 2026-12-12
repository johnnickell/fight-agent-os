"""Render the confirmed checkout flow; see README.md for revision-linked traces."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

REVISION = "63045d52f46dbb80aebcf42a92c70a85adb91041"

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
        inspect = Node("InspectCheckoutLink\nRead approved evidence only", nodeid="inspect")
        consent = Node("CheckoutLinkConfirmation\nIssue or verify exact consent", nodeid="consent")
        events = Node("CheckoutLinked / WorktreeLinked\nSuccess events after commit", nodeid="events")

    with Cluster("Installation adapter | verified read-only bind", graph_attr={"bgcolor": "#eef4fa"}):
        observe = Node("ApprovedRootCheckoutObserver\nHost locators + mount and Git facts", nodeid="observe")

    with Cluster("PostgreSQL | registered handlers own access", graph_attr={"bgcolor": "#fff7e6"}):
        reads = Node("PostgresProjectRepository / PostgresHostRepository\nCheckout and Worktree repository reads", nodeid="reads")
        write = Node("PostgresCheckoutRepository\nPostgresWorktreeRepository\nPostgresCheckoutLinkAudit", nodeid="write")

    preview >> Edge(label="1. QueryBus (indirect)") >> query
    query >> Edge(label="2. Read scope and claims") >> reads
    query >> Edge(label="2. Inspect location") >> inspect
    inspect >> Edge(label="3 and 6. Observe via CheckoutObserver") >> observe
    query >> Edge(label="4. Issue consent if qualified") >> consent
    confirm >> Edge(label="5. CommandBus (indirect)") >> link
    link >> Edge(label="6. Read scope and claims again") >> reads
    link >> Edge(label="6. Re-observe location") >> inspect
    link >> Edge(label="6. Verify consent") >> consent
    link >> Edge(label="7. Commit revision, links and audit together") >> write
    link >> Edge(label="8. After commit: dispatch success events") >> events
