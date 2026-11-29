"""Render the guarded dependency retirement flow."""
from pathlib import Path

from diagrams import Diagram, Edge, Node

with Diagram(
    'Guarded dependency retirement | Existing implementation\nDotted arrows: ordered host runtime flow',
    filename=str(Path(__file__).with_suffix('')),
    show=False,
    direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'pad': '0.3', 'ranksep': '0.65', 'splines': 'polyline'},
    node_attr={'fontname': 'DejaVu Sans', 'shape': 'box', 'fixedsize': 'false', 'labelloc': 'c',
               'width': '1.5', 'height': '0.6', 'margin': '0.15,0.1'},
    edge_attr={'fontname': 'DejaVu Sans', 'style': 'dotted'},
):
    finish = Node('WorktreeRemoval::remove\nTask down, publication, source, hooks', nodeid='finish')
    qualify = Node('DependencyRetirement::retire\nList four ignored roots and check physical ancestry', nodeid='qualify')
    protect = Node('SourceProtection::checkDependencyEntries\nCheck native protections on the selected installs', nodeid='protect')
    hold = Node('Hold source\nNo dependency root removed', nodeid='hold')
    recheck = Node('Before each root\nRecheck consumers, source, protections and inventory', nodeid='recheck')
    retire = Node('Run native recursive removal once for the exact root\nDo not cross filesystems or follow links\nCheck that the root is gone', nodeid='retire')
    partial = Node('Stop on failure\nPrior removals are not rolled back', nodeid='partial')
    final = Node('WorktreeRemoval::remove\nRepeat source and hook guards before non-force Worktrunk', nodeid='final')
    private = Node('Keep other ignored files\nReport the remaining source hold', nodeid='private')

    finish >> Edge(label='1. Verified published feature worktree') >> qualify
    qualify >> Edge(label='2. Present roots qualify') >> protect
    qualify >> Edge(label='Alias, tracked entry or unsafe root') >> hold
    qualify >> Edge(label='No installs present') >> final
    protect >> Edge(label='Filesystem hold') >> hold
    protect >> Edge(label='3. Initial guards pass') >> recheck
    recheck >> Edge(label='Consumer, protection or inventory hold') >> partial
    recheck >> Edge(label='Root passes') >> retire
    retire >> Edge(label='Native removal fails or leaves the root') >> partial
    retire >> Edge(label='More roots remain') >> recheck
    retire >> Edge(label='4. All roots gone') >> final
    final >> Edge(label='Other ignored data remains') >> private
