"""Render the installation diagnostics runtime interaction traced in README.md."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

with Diagram(
    'Installation diagnostics | Existing implementation\nDotted arrows: runtime calls or data',
    filename=str(Path(__file__).with_suffix('')),
    show=False,
    direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'pad': '0.25', 'nodesep': '0.35', 'ranksep': '0.4'},
    node_attr={'fontname': 'DejaVu Sans', 'shape': 'box', 'fixedsize': 'false', 'labelloc': 'c',
               'width': '1.7', 'height': '0.6', 'margin': '0.15,0.1'},
    edge_attr={'fontname': 'DejaVu Sans', 'style': 'dotted'},
):
    action = Node('HTTP entry · ApiActionSecurity →\nGetInstallationCapabilitiesAction', nodeid='admit')
    with Cluster('Application · registered query'):
        bus = Node('QueryBus · configured pipeline', nodeid='bus')
        handler = Node('GetInstallationCapabilitiesHandler', nodeid='handler')
    with Cluster('Installation adapter · read-only observations'):
        probe = Node('PlanningInstallationProbe\n1.5 s per external attempt', nodeid='probe')
        worker = Node('installation_capability_probe.php\nPostgreSQL, approved roots and HTTP', nodeid='worker')
        curl = Node('PHP cURL · private S3 and Mailpit\n1.25 s transfer · 32 KiB body cap', nodeid='curl')
        ingress = Node('Host ingress: not checkable\nNo process or network request', nodeid='ingress')
        mounts = Node('FPM read-only binds\nWorker script + shipped migrations', nodeid='mounts')
    with Cluster('Separate operator check · no PHP request'):
        host = Node('Host · ./bin/https check-ingress', nodeid='host')
        nginx = Node('Nginx · /_fight/https-ingress\nHTTP 204, no body', nodeid='nginx')
        host >> Edge(label='Verified HTTPS, 1.25 s') >> nginx
    responder = Node('HTTP output · InstallationCapabilitiesResponder\nSafe JSend JSON or text', nodeid='respond')
    action >> Edge(label='1. Admit and dispatch') >> bus
    bus >> Edge(label='2. Resolve handler') >> handler
    handler >> Edge(label='3. Observe via\nInstallationProbe') >> probe
    probe >> Edge(label='4a. Bounded subprocess') >> worker
    probe >> Edge(label='4c. Fixed result') >> ingress
    worker >> Edge(label='4b. Read HTTP in chunks') >> curl
    mounts >> Edge(label='Read-only files') >> worker
    handler >> Edge(label='5. Safe View (indirect:\nbus and Action)') >> responder
