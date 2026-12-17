"""Render the isolated allocation recovery boundary."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

with Diagram(
    'Interrupted worktree cleanup | Existing implementation\nDotted arrows: ordered calls or observations',
    filename=str(Path(__file__).with_suffix('')),
    show=False,
    direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'pad': '0.3', 'ranksep': '0.65', 'splines': 'polyline'},
    node_attr={'fontname': 'DejaVu Sans', 'shape': 'box', 'fixedsize': 'false', 'labelloc': 'c',
               'width': '1.5', 'height': '0.6', 'margin': '0.15,0.1'},
    edge_attr={'fontname': 'DejaVu Sans', 'style': 'dotted'},
):
    down = Node('bin/down --worktree\nSelect the exact original path', nodeid='down')
    with Cluster('Selected host runtime tooling'):
        recover = Node('Recovery::cleanup\nMatch the original allocation', nodeid='recovery')
        remove = Node('Teardown::registered\nRemove only observed resources', nodeid='teardown')
    record = Node('Private registration.json\nPending Compose input and original output identity\nOutside generated configuration and bind parents', nodeid='record')
    inventory = Node('Docker inventory\nDaemon and actual resource identities', nodeid='inventory')
    docker = Node('Same Docker daemon\nRemove and check exact resources', nodeid='docker')
    output = Node('Original output only\nHold on replacement or peer use', nodeid='output')

    down >> Edge(label='1. Resolve and request cleanup') >> recover
    recover >> Edge(label='2. Match original IDs or pending Compose evidence') >> inventory
    recover >> Edge(label='3. Save or reuse intent\n6. Close after both checks') >> record
    recover >> Edge(label='4. Apply the admitted effects') >> remove
    remove >> Edge(label='5a. Remove and verify absence') >> docker
    remove >> Edge(label='5b. Check identity and consumers, then verify absence') >> output
