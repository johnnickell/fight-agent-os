"""Render the framework preview request path; see README.md for source traces."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

REVISION = "7d01545c1bca3f1fe258e650b36f6a0e78448aa6"

with Diagram(
    "Framework HTTPS preview | existing implementation\n"
    f"Source: {REVISION}\n"
    "Dotted arrows: request path. Responses return along the same path.",
    filename=str(Path(__file__).with_suffix("")),
    outformat="png",
    show=False,
    direction="LR",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "16", "pad": "0.3", "ranksep": "0.85"},
    node_attr={"shape": "box", "fixedsize": "false", "fontname": "DejaVu Sans", "fontsize": "12"},
    edge_attr={"style": "dotted", "fontname": "DejaVu Sans", "fontsize": "11"},
):
    client = Node("HTTPS client", nodeid="client")
    with Cluster("Shared Fight ingress network"):
        ingress = Node("Fight ingress\nNginx", nodeid="ingress")
        gateway = Node("fight-https-preview\nTLS and exact Host checks", nodeid="gateway")
    with Cluster("Selected checkout's Compose bridge"):
        relay = Node("fight-preview-relay\nDocker endpoint lookup", nodeid="relay")
        backend = Node("Validated service\nHTTP backend", nodeid="backend")

    client >> Edge(label="1. HTTPS via front door") >> ingress
    ingress >> Edge(label="2. Verified HTTPS") >> gateway
    gateway >> Edge(label="3. HTTP via Unix socket") >> relay
    relay >> Edge(label="4. TCP to selected endpoint") >> backend
