"""Render the shared-zone enrollment flow; see README.md for source traces."""
from pathlib import Path
from diagrams import Cluster, Diagram, Edge, Node

REVISION = "f4f3285db4e998b78b49a5b1d615fc31697d5cf4"
with Diagram(
    "Shared-zone enrollment and routing | existing implementation\n"
    f"Source: {REVISION}\n"
    "Dotted arrows: runtime operations. DNS, trust and live readiness omitted.",
    filename=str(Path(__file__).with_suffix("")), show=False, outformat="png", direction="TB",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "16", "dpi": "110", "pad": "0.3", "ranksep": "0.65", "labelloc": "t"},
    node_attr={"shape": "box", "style": "rounded,filled", "fillcolor": "white", "fontname": "DejaVu Sans", "fontsize": "12", "fixedsize": "false", "height": "0.65", "labelloc": "c"},
    edge_attr={"style": "dotted", "fontname": "DejaVu Sans", "fontsize": "10"},
):
    operator = Node("Local operator\nExact enrolled zone owner", nodeid="operator")
    with Cluster("Canonical local Fight supplier"):
        plan = Node("DomainCommand\nPreview and apply assignment or reservation", nodeid="plan")
        registry = Node("hosts.json (v2)\nOwner + assignee UUID and primary Compose project\nReserved slug alone has no binding", nodeid="registry")
        binding = Node("DomainBinding\nVerify Git identity and bind exact flat name", nodeid="binding")
        routes = Node("routes.tmpl\nExact host, checkout ID and Compose project\nRender only an admitted, running HTTPS gateway", nodeid="routes")
    checkout = Node("Owner or assignee checkout\nOwn primary or TASK runtime", nodeid="checkout")
    operator >> Edge(label="1. Select owner, slug and optional repo") >> plan
    plan >> Edge(label="2. Recheck plan; assign or reserve") >> registry
    checkout >> Edge(label="3. Bind selected checkout") >> binding
    binding >> Edge(label="4. Check enrollment and save binding") >> registry
    registry >> Edge(label="5a. Supply exact binding") >> routes
    checkout >> Edge(label="5b. Offer running gateway") >> routes
