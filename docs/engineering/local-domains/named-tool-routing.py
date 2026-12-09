"""Render the named browser tool flow; see README.md for source traces."""
from pathlib import Path
from diagrams import Cluster, Diagram, Edge, Node

REVISION = "01a977ca9c70b7170631b28751e8e3b25af713e7"
with Diagram(
    "Named browser tool routing | existing implementation\n"
    f"Supplier source: {REVISION}\n"
    "Dotted arrows: runtime operations and data flow",
    filename=str(Path(__file__).with_suffix("")), show=False, outformat="png", direction="TB",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "16", "dpi": "110", "pad": "0.3", "ranksep": "0.65", "labelloc": "t", "splines": "polyline"},
    node_attr={"shape": "box", "style": "rounded,filled", "fillcolor": "white", "fontname": "DejaVu Sans", "fontsize": "12", "fixedsize": "false", "height": "0.65", "labelloc": "c"},
    edge_attr={"style": "dotted", "fontname": "DejaVu Sans", "fontsize": "10"},
):
    browser = Node("Workstation browser", nodeid="browser")
    offer = Node("Selected checkout's running https service\nFIGHT_LOCAL_CHECKOUT + FIGHT_LOCAL_TOOLS\nExact checkout path and Compose project", nodeid="offer")
    with Cluster("Shared Fight supplier"):
        plan = Node("DomainCommand and DomainTool\nExact approved plan + declared tool", nodeid="plan")
        binding = Node("hosts.json checkout binding\nNo tool authorization by default", nodeid="binding")
        route = Node("routes.tmpl and Nginx\nSaved choice and gateway offer must match\nNo matching route: no fallback", nodeid="route")
    with Cluster("Selected checkout (gateway contract)"):
        gateway = Node("https service, exact-name tool server :8443\nCheck raw Host and TLS SNI again", nodeid="gateway")
        backend = Node("Tool UI on checkout's private network\nNo published host port", nodeid="backend")
    plan >> Edge(label="1. Recheck plan and save one tool choice") >> binding
    binding >> Edge(label="2a. Supply authorized label and project") >> route
    offer >> Edge(label="2b. Offer the same tool") >> route
    browser >> Edge(label="3. Request exact tool name\nRaw Host and TLS SNI must match") >> route
    route >> Edge(label="4. Proxy HTTPS on ingress network\nVerify certificate and exact name") >> gateway
    gateway >> Edge(label="5. Forward HTTP to fixed backend") >> backend
