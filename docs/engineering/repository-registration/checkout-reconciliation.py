"""Render the match and relink request flow; see README.md for source traces."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

REVISION = "1484e7e1a2f4d998f28673666b70d4b329bdbb7b"

with Diagram(
    "Checkout reconciliation | existing implementation\n"
    f"Source: {REVISION}\n"
    "Dotted arrows: selected runtime calls or results, not static dependencies",
    filename=str(Path(__file__).with_suffix("")),
    outformat="png",
    show=False,
    direction="TB",
    graph_attr={
        "fontname": "DejaVu Sans", "fontsize": "16", "dpi": "125", "pad": "0.3",
        "splines": "spline", "nodesep": "0.35", "ranksep": "0.55",
    },
    node_attr={
        "shape": "box", "style": "rounded,filled", "fillcolor": "white",
        "fontname": "DejaVu Sans", "fontsize": "11", "fixedsize": "false",
        "width": "1.8", "height": "0.55", "labelloc": "c",
    },
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "10", "style": "dotted", "color": "#185b9d"},
):
    with Cluster("HTTP adapters — separate permission checks"):
        explain = Node("ExplainCheckoutMatchAction", nodeid="explain")
        relink = Node("RelinkCheckoutAction", nodeid="relink")
        response = Node("CheckoutMatchResponder\nSafe impact and expiring consent", nodeid="response")

    with Cluster("Application — registered handlers and reconciliation"):
        query = Node("ExplainCheckoutMatchHandler", nodeid="query")
        command = Node("RelinkCheckoutHandler", nodeid="command")
        inspect = Node("InspectCheckoutLink\nRead-only decisions and consent validation", nodeid="inspect")

    with Cluster("Read-only observation and domain policy"):
        observer = Node("Adapter: ApprovedRootCheckoutObserver\nContained Git / directory observations", nodeid="observer")
        policy = Node("Domain: Worktree\nMove / remount / replacement rules", nodeid="policy")

    with Cluster("Database adapters — one PostgreSQL transaction"):
        persisted = Node("PostgresCheckoutRepository\nPostgresWorktreeRepository\nPostgresCheckoutLinkAudit", nodeid="db")

    event = Node("Domain fact: CheckoutRelinked", nodeid="event")
    explain >> Edge(label="P1: indirectly via QueryBus") >> query
    query >> Edge(label="P2: explain") >> inspect
    query >> Edge(label="P3: view via Action") >> response
    relink >> Edge(label="C1: indirectly via CommandBus") >> command
    command >> Edge(label="C2: confirmRelink, before writes") >> inspect
    inspect >> Edge(label="E1: observe using injected port") >> observer
    inspect >> Edge(label="E2: check selected identity") >> policy
    command >> Edge(label="C3: revision, links and audit via unit of work") >> persisted
    command >> Edge(label="C4: event via dispatcher, after commit") >> event
