"""Render TASK worktree Mailpit admission and request paths; see README.md."""
from pathlib import Path
from diagrams import Cluster, Diagram, Edge, Node

with Diagram(
    "TASK worktree Mailpit inbox | existing implementation\nDotted arrows: runtime operations; source and limits in the caption",
    filename=str(Path(__file__).with_suffix("")), show=False, outformat="png", direction="TB",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "17", "dpi": "110", "pad": "0.3", "splines": "polyline"},
    node_attr={"shape": "box", "style": "rounded,filled", "fillcolor": "white", "fontname": "DejaVu Sans", "fontsize": "12", "fixedsize": "false", "height": "0.65", "labelloc": "c"},
    edge_attr={"style": "dotted", "fontname": "DejaVu Sans", "fontsize": "11"},
):
    operator = Node("bin/local-domain\nplan + apply", nodeid="operator")
    browser = Node("Local browser\nmail-{wt-slug}.local.{domain}", nodeid="browser")
    with Cluster("Fight supplier"):
        registry = Node("hosts.json\nWorktree binding + Compose opt-in", nodeid="registry")
        generator = Node("docker-gen | routes.tmpl\nOne namespace, binding and gateway\nMatch app host, UUID and Compose project\nDerive project from root + checkout path", nodeid="generator")
        ingress = Node("Shared Nginx\nExact Host and TLS server name", nodeid="ingress")
    with Cluster("TASK worktree"):
        gateway = Node("TLS gateway:8443\nShared and private networks\nExact inbox server, no app fallback", nodeid="gateway")
        inbox = Node("Mailpit UI:8025\nPrivate Compose network", nodeid="mailpit")
    operator >> Edge(label="Preview and record choice") >> registry
    registry >> Edge(label="Read TASK binding") >> generator
    gateway >> Edge(label="Offer app host, checkout UUID\n+ Compose project and path", constraint="false") >> generator
    generator >> Edge(label="Emit only on match") >> ingress
    browser >> Edge(label="1. HTTPS via existing front door") >> ingress
    ingress >> Edge(label="2. Verified HTTPS") >> gateway
    gateway >> Edge(label="3. Private HTTP") >> inbox
