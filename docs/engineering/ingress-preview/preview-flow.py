"""Render the two request paths of one checkout; see README.md for source traces."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

REVISION = "f007932f856efdce0ae270f3089e6b23cb4cca56"

with Diagram(
    "Same-checkout HTTPS preview | existing implementation\n"
    f"Source: {REVISION}\n"
    "Dotted arrows: request path. Responses return along the same path.",
    filename=str(Path(__file__).with_suffix("")),
    outformat="png",
    show=False,
    direction="LR",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "16", "pad": "0.3", "ranksep": "0.75"},
    node_attr={"shape": "box", "fixedsize": "false", "fontname": "DejaVu Sans", "fontsize": "12"},
    edge_attr={"style": "dotted", "fontname": "DejaVu Sans", "fontsize": "11"},
):
    client = Node("HTTPS client", nodeid="client")
    with Cluster("Shared Fight ingress network"):
        ingress = Node("Fight ingress\nNginx", nodeid="ingress")
        website_gateway = Node("fight-https-preview\nWebsite TLS gateway", nodeid="website_gateway")
        app_gateway = Node("fight-https-preview-app\nNamed app TLS gateway", nodeid="app_gateway")
    with Cluster("One checkout's Compose project and private bridge"):
        website_relay = Node("fight-preview-relay", nodeid="website_relay")
        app_relay = Node("fight-preview-relay-app", nodeid="app_relay")
        website = Node("Website backend", nodeid="website")
        app = Node("Named app backend", nodeid="app")

    client >> Edge(label="1. HTTPS") >> ingress
    ingress >> Edge(label="2. Exact website host") >> website_gateway
    ingress >> Edge(label="2. Exact named app host") >> app_gateway
    website_gateway >> Edge(label="3. Website Unix socket") >> website_relay
    app_gateway >> Edge(label="3. App Unix socket") >> app_relay
    website_relay >> Edge(label="4. HTTP to website") >> website
    app_relay >> Edge(label="4. HTTP to app") >> app
