"""Render the existing credential mail runtime flow; see README.md for traces."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

with Diagram(
    "Credential mail runtime flow | existing implementation\n"
    "Dotted arrow: runtime step | IDs match the source trace",
    filename=str(Path(__file__).with_suffix("")),
    outformat="png",
    show=False,
    direction="TB",
    graph_attr={
        "fontname": "DejaVu Sans", "pad": "0.25", "ranksep": "0.55", "splines": "spline",
    },
    node_attr={
        "shape": "box", "style": "rounded,filled", "fillcolor": "white",
        "fontname": "DejaVu Sans", "fontsize": "12", "fixedsize": "false",
        "width": "0", "height": "0.5",
    },
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "10"},
):
    with Cluster("1 | Agent OS: resolve, do not send"):
        http = Node("bootstrap/app.php\nHTTP boot", nodeid="http")
        cli = Node("CredentialDeliveryCommand\nWorker run preflight", nodeid="cli")
        config = Node(
            "config/application/credential_delivery.php\n"
            "Shared CredentialDeliveryProvider registration\n"
            "APP_CREDENTIAL_DELIVERY_ADAPTER selects\n"
            "APP_ENV restricts (no fallback)",
            nodeid="config",
        )

    with Cluster("2 | Access Control package", graph_attr={"labeljust": "r"}):
        handler = Node(
            "DeliverUserInvitationHandler /\nDeliverPasswordResetHandler\n"
            "Commit claim before calling the provider",
            nodeid="handler",
        )

    with Cluster("3 | Agent OS: mail adapters"):
        provider = Node("CredentialMailProvider\nUses configured MailDelivery indirectly", nodeid="provider")
        catcher = Node("CatcherMailDelivery", nodeid="catcher")
        resend = Node("ResendMailDelivery", nodeid="resend")

    mailpit = Node("Private local Mailpit", nodeid="mailpit")
    api = Node("External Resend API", nodeid="api")

    def step(source, target, label):
        source >> Edge(label=label, style="dotted") >> target

    step(http, config, "R1a: resolve")
    step(cli, config, "R1b: resolve")
    step(cli, handler, "D1: after preflight, dispatch due work\n(indirect via runner and command bus)")
    step(handler, provider, "D2: deliver after claim commit")
    step(provider, catcher, "D3a: via purpose adapter\nexplicit local catcher")
    step(provider, resend, "D3b: via purpose adapter\nexplicit hosted resend")
    step(catcher, mailpit, "D4a: SMTP send")
    step(resend, api, "D4b: HTTPS POST")
