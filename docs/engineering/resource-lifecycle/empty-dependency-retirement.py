"""Render the guarded empty-dependency retirement flow."""
from pathlib import Path

from diagrams import Diagram, Edge, Node

with Diagram(
    'Guarded empty-dependency retirement | Existing implementation\nDotted arrows: ordered host runtime flow',
    filename=str(Path(__file__).with_suffix('')),
    show=False,
    direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'pad': '0.3', 'ranksep': '0.65'},
    node_attr={'fontname': 'DejaVu Sans', 'shape': 'box', 'fixedsize': 'false', 'labelloc': 'c',
               'width': '1.5', 'height': '0.6', 'margin': '0.15,0.1'},
    edge_attr={'fontname': 'DejaVu Sans', 'style': 'dotted'},
):
    finish = Node('WorktreeRemoval::remove\nTask down, publication, source, hooks', nodeid='finish')
    qualify = Node('DependencyRetirement::retire\nCheck all exact roots and ignored data', nodeid='qualify')
    protect = Node('SourceProtection::check\nCheck consumers and filesystem protections', nodeid='protect')
    hold = Node('Hold source\nNo dependency root removed', nodeid='hold')
    retire = Node('rmdir\nFirst dependency deletion, empty roots only', nodeid='retire')
    final = Node('WorktreeRemoval::remove\nRepeat guards before non-force Worktrunk', nodeid='final')

    finish >> Edge(label='1. Delivered task with explicit opt-in') >> qualify
    qualify >> Edge(label='2. All roots qualify') >> protect
    qualify >> Edge(label='Nonempty or unqualified') >> hold
    protect >> Edge(label='Consumer or filesystem hold') >> hold
    protect >> Edge(label='3. Recheck each empty root') >> retire
    retire >> Edge(label='4. On success') >> final
