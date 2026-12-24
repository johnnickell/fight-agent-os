"""Trace the disposable ingress boundary; the adjacent README pins the implementation."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

with Diagram(
    'Disposable ingress verification | Existing implementation\nDotted arrows show runtime calls and transfers',
    filename=str(Path(__file__).with_suffix('')),
    show=False,
    direction='LR',
    graph_attr={'fontname': 'DejaVu Sans', 'pad': '0.25'},
    node_attr={'fontname': 'DejaVu Sans', 'shape': 'box', 'fixedsize': 'false', 'labelloc': 'c',
               'width': '1.6', 'height': '0.6', 'margin': '0.15,0.09'},
    edge_attr={'fontname': 'DejaVu Sans', 'style': 'dotted'},
):
    with Cluster('Workstation'):
        cli = Node('bin/project --ingress-fixture\nVerify the exact isolated guest ID', nodeid='cli')
        Node('Installed shared ingress\nNo fixture calls', nodeid='shared')
    with Cluster('Exact disposable OrbStack guest'):
        supplier = Node('Candidate supplier\nproject · local-domain · ingress', nodeid='supplier')
        engine = Node('Guest Docker engine\nRenderer and selected backend', nodeid='engine')
        client = Node('Guest HTTPS client\nLoopback DNS and fixture CA', nodeid='client')
        retired = Node('Native guest retirement\nRemove only the recorded ID', nodeid='retired')
    cli >> Edge(label='1. Transfer committed Git objects') >> supplier
    supplier >> Edge(label='2. Enroll, start and verify') >> engine
    supplier >> Edge(label='3. Return verified URLs') >> client
    client >> Edge(label='4. Request the selected HTTPS route') >> engine
    cli >> Edge(label='On success or failure: retire exact ID') >> retired
