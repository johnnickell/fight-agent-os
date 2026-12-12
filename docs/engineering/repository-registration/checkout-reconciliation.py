"""Render the match and relink request flow; see README.md for source traces."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

REVISION = "63045d52f46dbb80aebcf42a92c70a85adb91041"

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
        response = Node("CheckoutMatchResponder\nMap impact and consent to JSON", nodeid="response")

    with Cluster("Application — registered handlers and reconciliation"):
        query = Node("ExplainCheckoutMatchHandler", nodeid="query")
        command = Node("RelinkCheckoutHandler", nodeid="command")
        inspect = Node("InspectCheckoutLink\nRead approved evidence only", nodeid="inspect")
        consent = Node("CheckoutLinkConfirmation\nBind typed impact to exact consent", nodeid="consent")

    with Cluster("Read-only observation and domain policy"):
        observer = Node("Adapter: ApprovedRootCheckoutObserver\nContained Git / directory observations", nodeid="observer")
        policy = Node("Domain: Worktree\nCheck working or common directory continuity", nodeid="policy")

    with Cluster("PostgreSQL — handlers own access"):
        reads = Node("PostgresProjectRepository / PostgresHostRepository\nCheckout and Worktree repository reads", nodeid="reads")
        persisted = Node("PostgresCheckoutRepository\nPostgresWorktreeRepository\nPostgresCheckoutLinkAudit", nodeid="db")

    event = Node("Domain fact: CheckoutRelinked", nodeid="event")
    explain >> Edge(label="P1: via QueryBus") >> query
    query >> Edge(label="P2: read scope and claims") >> reads
    query >> Edge(label="P2: inspect") >> inspect
    query >> Edge(label="P2: check continuity") >> policy
    query >> Edge(label="P2: issue qualified proposal") >> consent
    query >> Edge(label="P3: view via Action") >> response
    relink >> Edge(label="C1: via CommandBus") >> command
    command >> Edge(label="C2: read current scope and claims") >> reads
    command >> Edge(label="C2: re-observe") >> inspect
    command >> Edge(label="C2: recheck continuity") >> policy
    command >> Edge(label="C2: verify exact consent") >> consent
    inspect >> Edge(label="E1: observe using injected port") >> observer
    command >> Edge(label="C3: revision, links and audit via unit of work") >> persisted
    command >> Edge(label="C4: event via dispatcher, after commit") >> event
